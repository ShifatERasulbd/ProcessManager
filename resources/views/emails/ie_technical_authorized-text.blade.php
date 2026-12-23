{!! $text->body !!}

Order: #{!! $order->id !!}
Style: {!! $order->style !!}
Item: {!! $order->item_name !!}
Customer: {!! $order->customer?->name !!}
Buying office: {!! $order->buyingOffice?->name !!}

SMV received: {!! $report->smv ?? '—' !!}
CM received: {!! $report->cm !== null ? '$'.$report->cm : '—' !!}
Requested from IE: {!! $report->ie_request_date?->format('M d, Y') ?? '—' !!}
Received from IE: {!! $report->ie_receive_date?->format('M d, Y') ?? '—' !!}
Delay or advance: {!! $variance !!} ({!! $deadlineDays !!}-day deadline)
Authorized on: {!! $report->authorized_on?->format('M d, Y') !!}
Authorized by: {!! $authorizedBy->name !!}{!! $signature ? ' (signed)' : '' !!}

{!! $text->button !!}: {!! $orderUrl !!}
@if ($text->footer !== '')

{!! $text->footer !!}
@endif
