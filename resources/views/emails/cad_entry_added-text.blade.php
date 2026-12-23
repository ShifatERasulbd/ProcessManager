{!! $text->body !!}

Order: #{!! $order->id !!}
Style: {!! $order->style !!}
Item: {!! $order->item_name !!}
Customer: {!! $order->customer?->name !!}
Buying office: {!! $order->buyingOffice?->name !!}

@foreach ($values as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach
Entered by: {!! $enteredBy->name !!}, {!! $entry->created_at?->format('M d, Y') !!}

{!! $text->button !!}: {!! $orderUrl !!}
@if ($text->footer !== '')

{!! $text->footer !!}
@endif
