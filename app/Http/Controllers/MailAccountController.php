<?php

namespace App\Http\Controllers;

use App\Mail\MailboxConnectedMail;
use App\Models\UserMailAccount;
use App\Services\SupplierMail\Microsoft365;
use App\Services\SupplierMail\SendAsUser;
use App\Services\SupplierMail\UserMailbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The signed-in user's own mailbox (SMTP account), on their profile. With
 * one connected, the emails they send to suppliers go out through it, from
 * their own address. Every action is on the signed-in user's own mailbox,
 * so nobody can see or change another person's. The password is never sent
 * back.
 */
class MailAccountController extends Controller
{
    /** The connected mailbox, and whether the company's Microsoft 365 sends for the user instead (nothing to connect then). */
    public function show(Request $request, Microsoft365 $microsoft): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'account' => $user->mailAccount?->present(),
            'email' => $user->email,
            'microsoft365' => $microsoft->covers($user->email),
        ]);
    }

    /**
     * Connects the mailbox, or changes its settings, after signing in to it
     * to check them. The saved password is kept when none is given, unless
     * the server or username changes: then it must be typed again, so a
     * saved password can never be sent to a different server.
     */
    public function update(Request $request, UserMailbox $mailbox): JsonResponse
    {
        $user = $request->user();
        $account = $user->mailAccount;

        $request->merge([
            'host' => is_string($request->input('host')) ? Str::lower(trim($request->input('host'))) : $request->input('host'),
            'username' => is_string($request->input('username')) ? trim($request->input('username')) : $request->input('username'),
        ]);

        $sameLogin = $account !== null
            && strcasecmp($account->host, (string) $request->input('host')) === 0
            && strcasecmp($account->username, (string) $request->input('username')) === 0;

        $validated = $request->validate(
            [
                'host' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/'],
                'port' => ['required', 'integer', Rule::in(UserMailAccount::PORTS)],
                'security' => ['required', 'string', Rule::in([UserMailAccount::SECURITY_SSL, UserMailAccount::SECURITY_STARTTLS])],
                'username' => ['required', 'string', 'max:255'],
                'password' => [$sameLogin ? 'nullable' : 'required', 'string', 'max:255'],
            ],
            [
                'host.regex' => 'Enter a server name such as mail.example.com.',
                'port.in' => 'Use port '.implode(', ', UserMailAccount::PORTS).'.',
                'password.required' => $account === null ? 'Enter the password of your email account.' : 'Enter the password again: the server or username changed.',
            ],
            ['host' => 'server', 'username' => 'username'],
        );

        $settings = [
            'host' => $validated['host'],
            'port' => (int) $validated['port'],
            'security' => $validated['security'],
            'username' => $validated['username'],
            'password' => filled($validated['password'] ?? null) ? $validated['password'] : $account->password,
        ];

        if (($error = $mailbox->verify($settings)) !== null) {
            throw ValidationException::withMessages(['connection' => $error]);
        }

        $account ??= $user->mailAccount()->make();
        $account->fill([...$settings, 'verified_at' => now()])->save();
        $user->setRelation('mailAccount', $account);

        activity('User')->causedBy($user)->performedOn($user)->event('updated')
            ->withProperties(['host' => $settings['host'], 'username' => $settings['username']])
            ->log('Connected their mailbox '.$settings['username']);

        return response()->json(['account' => $account->present()]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->mailAccount !== null) {
            $username = $user->mailAccount->username;
            $user->mailAccount->delete();
            $user->unsetRelation('mailAccount');

            activity('User')->causedBy($user)->performedOn($user)->event('updated')->log("Disconnected their mailbox {$username}");
        }

        return response()->json(['account' => null]);
    }

    /**
     * Sends a test email to the user's own address, the way their supplier
     * emails go: through Microsoft 365 when it sends for them, otherwise
     * through the mailbox they connected.
     */
    public function test(Request $request, SendAsUser $sendAs): JsonResponse
    {
        $user = $request->user();

        abort_if(blank($user->email), 422, 'Your profile has no email address to send the test to.');
        abort_if($sendAs->via($user) === SendAsUser::VIA_COMPANY, 422, 'Connect your mailbox first.');

        try {
            Mail::mailer($sendAs->mailer($user))->to($user->email)->send(new MailboxConnectedMail($user));
        } catch (Throwable $exception) {
            Log::warning("Test email through {$user->email}'s mailbox failed: {$exception->getMessage()}", [
                'user_id' => $user->id,
                ...$sendAs->server($user),
            ]);

            return response()->json(['message' => $sendAs->describe($exception, $user)], 502);
        }

        return response()->json(['message' => "Test email sent to {$user->email}.", 'to' => $user->email]);
    }
}
