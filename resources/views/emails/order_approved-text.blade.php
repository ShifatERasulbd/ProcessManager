{!! $text->body !!}

Order: #{!! $order->id !!}
Style: {!! $order->style !!}
Item: {!! $order->item_name !!}
Quantity: {!! number_format($order->order_qty) !!}
Buying office: {!! $order->buyingOffice->name !!}
Customer: {!! $order->customer->name !!}
Inquiry date: {!! $order->inquiry_date->format('M d, Y') !!}

{!! $text->button !!}: {!! $ordersUrl !!}
@if ($text->footer !== '')

{!! $text->footer !!}
@endif
