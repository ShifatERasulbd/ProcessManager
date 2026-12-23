<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subjectLine }}</title>
</head>
<body style="margin:0; padding:0; background-color:#f1f5f9; font-family:Arial, Helvetica, sans-serif; color:#0f172a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9; padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px; background-color:#ffffff; border-radius:16px;">
                    <tr>
                        <td style="padding:32px; font-size:15px; line-height:1.6;">
                            {!! nl2br(e($body)) !!}

                            @if ($fileNames !== [])
                                <p style="margin:24px 0 8px; font-size:13px; font-weight:bold; color:#475569;">Attached files</p>
                                <ul style="margin:0; padding-left:20px; font-size:13px; color:#475569;">
                                    @foreach ($fileNames as $fileName)
                                        <li>{{ $fileName }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </td>
                    </tr>
                    @if ($text->footer !== '')
                        <tr>
                            <td style="padding:16px 32px 24px; border-top:1px solid #e2e8f0; font-size:12px; line-height:1.6; color:#64748b;">
                                @foreach ($text->paragraphs('footer') as $paragraph)
                                    <p style="margin:0 0 {{ $loop->last ? '0' : '8px' }};">{{ \App\Services\EmailTemplates\EmailText::html($paragraph) }}</p>
                                @endforeach
                            </td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
