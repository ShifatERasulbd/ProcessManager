import { Loader2, MailCheck, Pencil, Send, Unplug } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';

import { FIELD_INPUT_CLASS, FormField, FormSection, InlineAlert, LoadingState, PrimaryButton, StatusPill } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { firstError, withoutError } from '@/lib/form-errors';
import { cn } from '@/lib/utils';
import { disconnectMailAccount, fetchMailAccount, saveMailAccount, sendMailAccountTest } from '@/pages/User/api';

const SECURITY_OPTIONS = [
    { value: 'ssl', label: 'SSL', port: 465 },
    { value: 'starttls', label: 'STARTTLS', port: 587 },
];

const PORTS = [465, 587, 25, 2525];

const SELECT_CLASS = cn(FIELD_INPUT_CLASS, 'w-full border px-3 text-sm');

const securityLabel = (value) => SECURITY_OPTIONS.find((option) => option.value === value)?.label ?? value;

const formatDate = (value) => (value ? new Date(value).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : '');

function blankForm(account, email) {
    return {
        host: account?.host ?? (email?.includes('@') ? `mail.${email.split('@')[1]}` : ''),
        port: account?.port ?? 465,
        security: account?.security ?? 'ssl',
        username: account?.username ?? email ?? '',
        password: '',
    };
}

/**
 * The user's own mailbox, on their profile. Every email the system sends
 * for them goes out through it, from their own address: through the
 * company's Microsoft 365 when it is set up for them, else through the
 * account they connect here. Without either, they go out through the company
 * mail server, still from their own address. Saving signs in to the mail server first;
 * the password is never shown again. Saved on its own, apart from the
 * profile form above it.
 */
export default function MailAccountPanel({ email, onChanged }) {
    const [account, setAccount] = useState(null);
    // The company's Microsoft 365 sends for this user: nothing to connect.
    const [viaMicrosoft, setViaMicrosoft] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [isEditing, setIsEditing] = useState(false);
    const [form, setForm] = useState(() => blankForm(null, email));
    const [errors, setErrors] = useState({});
    const [busy, setBusy] = useState(''); // 'saving' | 'testing' | 'disconnecting'

    useEffect(() => {
        let ignore = false;

        fetchMailAccount()
            .then((result) => {
                if (!ignore) {
                    setAccount(result?.account ?? null);
                    setViaMicrosoft(Boolean(result?.microsoft365));
                }
            })
            .catch((error) => {
                if (!ignore) setLoadError(error.message || 'Failed to load your mailbox settings.');
            })
            .finally(() => {
                if (!ignore) setIsLoading(false);
            });

        return () => {
            ignore = true;
        };
    }, []);

    const startEditing = () => {
        setForm(blankForm(account, email));
        setErrors({});
        setIsEditing(true);
    };

    const change = (field, value) => {
        setForm((previous) => {
            const next = { ...previous, [field]: value };
            // Picking the security picks its usual port.
            if (field === 'security') {
                next.port = SECURITY_OPTIONS.find((option) => option.value === value)?.port ?? previous.port;
            }
            return next;
        });
        setErrors((previous) => withoutError(withoutError(previous, field), 'connection'));
    };

    // The saved password is reused only for the same server and username.
    const needsPassword =
        !account || account.host !== form.host.trim().toLowerCase() || account.username.toLowerCase() !== form.username.trim().toLowerCase();

    const save = async (event) => {
        event.preventDefault();

        const clientErrors = {};
        if (!form.host.trim()) clientErrors.host = ['Enter the mail server.'];
        if (!form.username.trim()) clientErrors.username = ['Enter the username.'];
        if (needsPassword && !form.password) clientErrors.password = ['Enter the password of your email account.'];
        if (Object.keys(clientErrors).length > 0) {
            setErrors(clientErrors);
            return;
        }

        setBusy('saving');
        setErrors({});

        try {
            const result = await saveMailAccount({
                host: form.host.trim(),
                port: Number(form.port),
                security: form.security,
                username: form.username.trim(),
                ...(form.password ? { password: form.password } : {}),
            });
            setAccount(result.account);
            setIsEditing(false);
            setForm((previous) => ({ ...previous, password: '' }));
            onChanged?.();
            toast.success(`Mailbox connected. Your supplier emails now go out from ${email || result.account.username}.`, {
                style: { color: '#16a34a' },
            });
        } catch (error) {
            const fieldErrors = error.payload?.errors;
            if (fieldErrors) {
                setErrors(fieldErrors);
            } else {
                setErrors({ connection: [error.message || 'Failed to save your mailbox.'] });
            }
        } finally {
            setBusy('');
        }
    };

    const sendTest = async () => {
        setBusy('testing');
        try {
            const result = await sendMailAccountTest();
            toast.success(`${result.message} Check that it shows your address as the sender.`, { style: { color: '#16a34a' } });
        } catch (error) {
            toast.error(error.message || 'The test email could not be sent.', { style: { color: '#dc2626' } });
        } finally {
            setBusy('');
        }
    };

    const disconnect = async () => {
        if (!window.confirm('Disconnect your mailbox? Your supplier emails will go out through the company mailbox again.')) {
            return;
        }

        setBusy('disconnecting');
        try {
            await disconnectMailAccount();
            setAccount(null);
            setIsEditing(false);
            onChanged?.();
            toast.success('Mailbox disconnected.', { style: { color: '#16a34a' } });
        } catch (error) {
            toast.error(error.message || 'Failed to disconnect your mailbox.', { style: { color: '#dc2626' } });
        } finally {
            setBusy('');
        }
    };

    let status = <StatusPill tone="slate">Company mailbox</StatusPill>;
    if (viaMicrosoft) {
        status = <StatusPill tone="emerald">Microsoft 365</StatusPill>;
    } else if (account) {
        status = <StatusPill tone="emerald">Connected</StatusPill>;
    }

    const testButton = (
        <Button type="button" variant="outline" className="h-9 rounded-lg" onClick={sendTest} disabled={Boolean(busy)}>
            {busy === 'testing' ? <Loader2 className="h-4 w-4 animate-spin" /> : <Send className="h-4 w-4" />}
            {busy === 'testing' ? 'Sending...' : 'Send Test Email'}
        </Button>
    );

    let body;
    if (isLoading) {
        body = <LoadingState label="Loading your mailbox..." />;
    } else if (loadError) {
        body = <InlineAlert tone="red">{loadError}</InlineAlert>;
    } else if (viaMicrosoft) {
        body = (
            <div className="space-y-4">
                <p className="text-sm text-slate-700">
                    Your supplier emails go out from <span className="font-semibold">{email}</span> through the company&apos;s Microsoft 365, and
                    a copy is kept in your Outlook Sent Items. There is nothing to set up here.
                </p>
                <div className="flex flex-wrap gap-2">{testButton}</div>
            </div>
        );
    } else if (isEditing) {
        body = (
            <form onSubmit={save} noValidate className="space-y-5">
                {errors.connection && (
                    <InlineAlert tone="red" title="Could not sign in to your mailbox">
                        {firstError(errors, 'connection')}
                    </InlineAlert>
                )}

                <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <FormField
                        label="Mail Server (SMTP)"
                        htmlFor="mailbox-host"
                        required
                        error={firstError(errors, 'host')}
                        hint="Your email provider's outgoing server, e.g. mail.yourdomain.com. In cPanel: Email Accounts → Connect Devices."
                    >
                        <Input
                            id="mailbox-host"
                            value={form.host}
                            onChange={(event) => change('host', event.target.value)}
                            placeholder="mail.yourdomain.com"
                            autoComplete="off"
                            disabled={Boolean(busy)}
                            aria-invalid={Boolean(errors.host)}
                            className={FIELD_INPUT_CLASS}
                        />
                    </FormField>

                    <div className="grid grid-cols-2 gap-4">
                        <FormField label="Security" htmlFor="mailbox-security" required error={firstError(errors, 'security')}>
                            <select
                                id="mailbox-security"
                                value={form.security}
                                onChange={(event) => change('security', event.target.value)}
                                disabled={Boolean(busy)}
                                className={SELECT_CLASS}
                            >
                                {SECURITY_OPTIONS.map((option) => (
                                    <option key={option.value} value={option.value}>
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </FormField>
                        <FormField label="Port" htmlFor="mailbox-port" required error={firstError(errors, 'port')}>
                            <select
                                id="mailbox-port"
                                value={form.port}
                                onChange={(event) => change('port', Number(event.target.value))}
                                disabled={Boolean(busy)}
                                className={SELECT_CLASS}
                            >
                                {PORTS.map((port) => (
                                    <option key={port} value={port}>
                                        {port}
                                    </option>
                                ))}
                            </select>
                        </FormField>
                    </div>

                    <FormField
                        label="Username"
                        htmlFor="mailbox-username"
                        required
                        error={firstError(errors, 'username')}
                        hint="Usually your full email address."
                    >
                        <Input
                            id="mailbox-username"
                            value={form.username}
                            onChange={(event) => change('username', event.target.value)}
                            autoComplete="off"
                            disabled={Boolean(busy)}
                            aria-invalid={Boolean(errors.username)}
                            className={FIELD_INPUT_CLASS}
                        />
                    </FormField>

                    <FormField
                        label="Password"
                        htmlFor="mailbox-password"
                        required={needsPassword}
                        error={firstError(errors, 'password')}
                        hint={
                            needsPassword
                                ? 'The password of this email account. It is stored encrypted and never shown again.'
                                : 'Leave it empty to keep the saved password.'
                        }
                    >
                        <Input
                            id="mailbox-password"
                            type="password"
                            value={form.password}
                            onChange={(event) => change('password', event.target.value)}
                            placeholder={needsPassword ? '' : '••••••••'}
                            autoComplete="new-password"
                            disabled={Boolean(busy)}
                            aria-invalid={Boolean(errors.password)}
                            className={FIELD_INPUT_CLASS}
                        />
                    </FormField>
                </div>

                <div className="flex flex-col-reverse gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                    <p className="text-xs text-slate-500">Saving signs in to your mail server to check these settings. Nothing is sent.</p>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={() => setIsEditing(false)} disabled={Boolean(busy)}>
                            Cancel
                        </Button>
                        <PrimaryButton type="submit" className="h-10 px-5" disabled={Boolean(busy)}>
                            {busy === 'saving' ? <Loader2 className="animate-spin" /> : <MailCheck />}
                            {busy === 'saving' ? 'Checking...' : account ? 'Save & Check' : 'Connect & Check'}
                        </PrimaryButton>
                    </div>
                </div>
            </form>
        );
    } else if (account) {
        body = (
            <div className="space-y-4">
                <p className="text-sm text-slate-700">
                    Your supplier emails go out from <span className="font-semibold">{email || account.username}</span>, through{' '}
                    <span className="font-medium">{account.username}</span> on {account.host}:{account.port} ({securityLabel(account.security)}).
                    {account.verified_at && <span className="text-slate-500"> Checked {formatDate(account.verified_at)}.</span>}
                </p>
                <div className="flex flex-wrap gap-2">
                    {testButton}
                    <Button type="button" variant="outline" className="h-9 rounded-lg" onClick={startEditing} disabled={Boolean(busy)}>
                        <Pencil className="h-4 w-4" /> Change Settings
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        className="h-9 rounded-lg text-red-600 hover:bg-red-50 hover:text-red-700"
                        onClick={disconnect}
                        disabled={Boolean(busy)}
                    >
                        <Unplug className="h-4 w-4" /> Disconnect
                    </Button>
                </div>
            </div>
        );
    } else {
        body = (
            <div className="space-y-4">
                <p className="text-sm text-slate-700">
                    Your emails go out from {email ? <span className="font-semibold">{email}</span> : 'your address'} through the company
                    mail server. To send through your own email account instead, connect it here.
                </p>
                <PrimaryButton type="button" className="h-10 px-5" onClick={startEditing}>
                    <MailCheck /> Connect My Mailbox
                </PrimaryButton>
            </div>
        );
    }

    return (
        <FormSection
            icon={MailCheck}
            title="Email Sending"
            description="The email account your emails to suppliers go out through. Saved on its own, apart from the profile above."
            actions={!isLoading && !loadError ? status : null}
        >
            {body}
        </FormSection>
    );
}
