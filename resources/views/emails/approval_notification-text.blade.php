{!! $text->body !!}

{!! 'Style '.$order->style.($order->item_name ? ' · '.$order->item_name : '') !!}
{!! collect($details['figures'])->map(fn ($figure) => $figure['label'].': '.$figure['value'])->implode(' | ') !!}

{!! $text->button !!}: {!! $approvalUrl !!}
@foreach ($details['sections'] as $section)

{!! mb_strtoupper($section['title']) !!}
@foreach ($section['rows'] as $row)
{!! $row['label'] !!}: {!! collect([$row['value'], $row['aside'] ?? ''])->filter(fn ($part) => $part !== '')->implode(' — ') !!}
@endforeach
@endforeach

{!! $text->button !!}: {!! $approvalUrl !!}
@if ($text->footer !== '')

{!! $text->footer !!}
@endif
