{!! $text->body !!}
@if ($buttonUrl)

{!! $text->button !!}: {!! $buttonUrl !!}
@endif
@if ($text->footer !== '')

{!! $text->footer !!}
@endif
