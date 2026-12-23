{!! $text->body !!}

@foreach ($lines as $line)
Style {!! $line['order']->style !!} · {!! $line['order']->item_name !!} ({!! $line['filled'] !!} of {!! $total !!} filled)
Order #{!! $line['order']->id !!} · {!! $line['order']->customer?->name !!} · {!! $line['order']->buyingOffice?->name !!}
Missing: {!! implode(', ', $line['missing']) !!}
{!! $text->button !!}: {!! $line['url'] !!}

@endforeach
@if ($text->footer !== '')
{!! $text->footer !!}
@endif
