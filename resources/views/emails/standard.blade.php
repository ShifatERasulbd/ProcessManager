<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $text->subject }}</title>
</head>
<body style="margin:0; padding:0; background-color:#f1f5f9; font-family:Arial, Helvetica, sans-serif; color:#0f172a;">
    <div style="display:none; max-height:0; overflow:hidden;">
        {{ $text->preheader() }}
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9; padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px; background-color:#ffffff; border-radius:16px;">
                    <tr>
                        <td style="padding:32px;">
                            @if ($text->heading !== '')
                                <h1 style="margin:0 0 20px; font-size:22px; line-height:1.3; color:#0f172a;">{{ $text->heading }}</h1>
                            @endif

                            @include('emails.partials.paragraphs', ['paragraphs' => $text->paragraphs('body')])

                            @if ($buttonUrl)
                                <table role="presentation" cellpadding="0" cellspacing="0" style="margin:4px 0 24px;">
                                    <tr>
                                        <td style="border-radius:10px; background-color:#2563eb;">
                                            <a href="{{ $buttonUrl }}" style="display:inline-block; padding:12px 28px; font-size:15px; font-weight:bold; color:#ffffff; text-decoration:none;">{{ $text->button }}</a>
                                        </td>
                                    </tr>
                                </table>

                                <p style="margin:0 0 8px; font-size:13px; line-height:1.6; color:#64748b;">
                                    If the button does not work, open this link: <a href="{{ $buttonUrl }}" style="color:#2563eb; word-break:break-all;">{{ $buttonUrl }}</a>
                                </p>
                            @endif

                            @include('emails.partials.paragraphs', ['paragraphs' => $text->paragraphs('footer'), 'note' => true])
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
