{!! $text->body !!}

Order: #{!! $order->id !!}
Style: {!! $order->style !!}
Item: {!! $order->item_name !!}
Customer: {!! $order->customer?->name !!}
Buying office: {!! $order->buyingOffice?->name !!}

@foreach ($values as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach
Submitted by: {!! $submittedBy->name !!}

{!! $text->button !!}: {!! $orderUrl !!}
@if ($text->footer !== '')

{!! $text->footer !!}
@endif
