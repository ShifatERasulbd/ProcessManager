{{--
    The approval request (OrderApprovalMail): the template's text, the order's
    key figures, then every part of the order (App\Support\OrderApprovalDetails),
    so a superior can decide from the email, with a button to approve it.
--}}
@php
    $tones = ['late' => '#b91c1c', 'early' => '#047857', 'on_time' => '#1d4ed8', 'strong' => '#0f172a'];
    $title = 'Style '.$order->style.($order->item_name ? ' · '.$order->item_name : '');
    $subtitle = collect([$order->customer?->name, $order->buyingOffice?->name, $order->creator?->name ? 'Merchandiser '.$order->creator->name : null])->filter()->implode(' · ');
@endphp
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
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px; background-color:#ffffff; border-radius:16px;">
                    <tr>
                        <td style="padding:32px 32px 4px;">
                            <p style="margin:0 0 8px; font-size:12px; font-weight:bold; letter-spacing:0.08em; text-transform:uppercase; color:#2563eb;">Approval request · Order #{{ $order->id }}</p>
                            <h1 style="margin:0 0 20px; font-size:22px; line-height:1.3; color:#0f172a;">{{ $text->heading }}</h1>

                            @include('emails.partials.paragraphs', ['paragraphs' => $text->paragraphs('body')])
                        </td>
                    </tr>

                    {{-- The order at a glance --}}
                    <tr>
                        <td style="padding:0 32px 20px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#eff6ff; border:1px solid #bfdbfe; border-radius:12px;">
                                <tr>
                                    <td colspan="{{ count($details['figures']) }}" style="padding:16px 18px 4px;">
                                        <p style="margin:0; font-size:18px; font-weight:bold; line-height:1.3; color:#0f172a;">{{ $title }}</p>
                                        @if ($subtitle !== '')
                                            <p style="margin:4px 0 0; font-size:13px; line-height:1.5; color:#475569;">{{ $subtitle }}</p>
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    @foreach ($details['figures'] as $figure)
                                        <td width="{{ floor(100 / count($details['figures'])) }}%" valign="top" style="padding:12px 18px 16px;">
                                            <p style="margin:0; font-size:11px; font-weight:bold; letter-spacing:0.06em; text-transform:uppercase; color:#64748b;">{{ $figure['label'] }}</p>
                                            <p style="margin:4px 0 0; font-size:18px; font-weight:bold; line-height:1.3; color:#0f172a;">{{ $figure['value'] }}</p>
                                        </td>
                                    @endforeach
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:0 32px 28px;">
                            <table role="presentation" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td style="border-radius:10px; background-color:#2563eb;">
                                        <a href="{{ $approvalUrl }}" style="display:inline-block; padding:12px 28px; font-size:15px; font-weight:bold; color:#ffffff; text-decoration:none;">{{ $text->button }}</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Every part of the order --}}
                    @foreach ($details['sections'] as $section)
                        @php
                            $columns = $section['columns'] ?? null;
                            $span = $columns !== null ? count($columns) : 2;
                        @endphp
                        <tr>
                            <td style="padding:0 32px 16px;">
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e2e8f0; border-radius:12px; border-collapse:separate;">
                                    <tr>
                                        <td colspan="{{ $span }}" style="padding:11px 16px; background-color:#f8fafc; border-bottom:1px solid #e2e8f0; border-radius:12px 12px 0 0; font-size:12px; font-weight:bold; letter-spacing:0.06em; text-transform:uppercase; color:#334155;">{{ $section['title'] }}</td>
                                    </tr>
                                    @if ($columns !== null)
                                        <tr>
                                            @foreach ($columns as $column)
                                                <td @if ($loop->last) align="right" @endif style="padding:8px 16px 2px; font-size:11px; font-weight:bold; letter-spacing:0.04em; text-transform:uppercase; color:#94a3b8;">{{ $column }}</td>
                                            @endforeach
                                        </tr>
                                    @endif
                                    @foreach ($section['rows'] as $row)
                                        @php
                                            $border = $loop->first ? '' : ' border-top:1px solid #f1f5f9;';
                                            $tone = $tones[$row['tone'] ?? ''] ?? null;
                                        @endphp
                                        <tr>
                                            <td valign="top" style="padding:9px 16px; width:38%; font-size:13px; line-height:1.5; color:#64748b;{{ $border }}">{{ $row['label'] }}</td>
                                            <td valign="top" style="padding:9px 16px; font-size:14px; line-height:1.5; color:{{ $tone ?? '#0f172a' }};{{ $tone ? ' font-weight:bold;' : '' }}{{ $border }}">{{ $row['value'] }}</td>
                                            @if ($columns !== null)
                                                <td valign="top" align="right" style="padding:9px 16px; font-size:14px; line-height:1.5; font-weight:bold; color:#0f172a; white-space:nowrap;{{ $border }}">{{ $row['aside'] ?? '' }}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </table>
                            </td>
                        </tr>
                    @endforeach

                    <tr>
                        <td style="padding:12px 32px 32px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
                                <tr>
                                    <td style="border-radius:10px; background-color:#2563eb;">
                                        <a href="{{ $approvalUrl }}" style="display:inline-block; padding:12px 28px; font-size:15px; font-weight:bold; color:#ffffff; text-decoration:none;">{{ $text->button }}</a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0 0 8px; font-size:13px; line-height:1.6; color:#64748b;">
                                If the button does not work, open this link: <a href="{{ $approvalUrl }}" style="color:#2563eb; word-break:break-all;">{{ $approvalUrl }}</a>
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
