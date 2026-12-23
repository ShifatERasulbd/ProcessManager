{!! $body !!}
@if ($fileNames !== [])

Attached files:
@foreach ($fileNames as $fileName)
- {!! $fileName !!}
@endforeach
@endif
@if ($text->footer !== '')

--
{!! $text->footer !!}
@endif
