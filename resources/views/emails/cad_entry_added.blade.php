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
                            <h1 style="margin:0 0 20px; font-size:22px; line-height:1.3; color:#0f172a;">{{ $text->heading }}</h1>

                            @include('emails.partials.paragraphs', ['paragraphs' => $text->paragraphs('body')])

                            <p style="margin:0 0 8px; font-size:13px; font-weight:bold; color:#64748b; text-transform:uppercase; letter-spacing:0.05em;">Order</p>
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px; background-color:#f8fafc; border:1px solid #e2e8f0; border-radius:12px;">
                                <tr>
                                    <td style="padding:14px 16px 6px; font-size:13px; color:#64748b; width:160px;">Order</td>
                                    <td style="padding:14px 16px 6px; font-size:15px; font-weight:bold;">#{{ $order->id }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:6px 16px; font-size:13px; color:#64748b; width:160px;">Style</td>
                                    <td style="padding:6px 16px; font-size:15px;">{{ $order->style }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:6px 16px; font-size:13px; color:#64748b; width:160px;">Item</td>
                                    <td style="padding:6px 16px; font-size:15px;">{{ $order->item_name }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:6px 16px; font-size:13px; color:#64748b; width:160px;">Customer</td>
                                    <td style="padding:6px 16px; font-size:15px;">{{ $order->customer?->name }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:6px 16px 14px; font-size:13px; color:#64748b; width:160px;">Buying office</td>
                                    <td style="padding:6px 16px 14px; font-size:15px;">{{ $order->buyingOffice?->name }}</td>
                                </tr>
                            </table>

                            <p style="margin:0 0 8px; font-size:13px; font-weight:bold; color:#64748b; text-transform:uppercase; letter-spacing:0.05em;">CAD</p>
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px; background-color:#f8fafc; border:1px solid #e2e8f0; border-radius:12px;">
                                @foreach ($values as $label => $value)
                                    <tr>
                                        <td style="padding:{{ $loop->first ? '14px' : '6px' }} 16px 6px; font-size:13px; color:#64748b; width:160px;">{{ $label }}</td>
                                        <td style="padding:{{ $loop->first ? '14px' : '6px' }} 16px 6px; font-size:15px; font-weight:bold;">{{ $value }}</td>
                                    </tr>
                                @endforeach
                                <tr>
                                    <td style="padding:6px 16px 14px; font-size:13px; color:#64748b; width:160px;">Entered by</td>
                                    <td style="padding:6px 16px 14px; font-size:15px;">{{ $enteredBy->name }}, {{ $entry->created_at?->format('M d, Y') }}</td>
                                </tr>
                            </table>

                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
                                <tr>
                                    <td style="border-radius:10px; background-color:#2563eb;">
                                        <a href="{{ $orderUrl }}" style="display:inline-block; padding:12px 28px; font-size:15px; font-weight:bold; color:#ffffff; text-decoration:none;">{{ $text->button }}</a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0 0 8px; font-size:13px; line-height:1.6; color:#64748b;">
                                If the button does not work, open this link: <a href="{{ $orderUrl }}" style="color:#2563eb; word-break:break-all;">{{ $orderUrl }}</a>
                            </p>

                            @include('emails.partials.paragraphs', ['paragraphs' => $text->paragraphs('footer'), 'note' => true])
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
