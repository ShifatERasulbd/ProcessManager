{{-- Plain text: {!! !!} so characters such as & and < are not turned into HTML entities. --}}
{!! $text->body !!}

Email: {!! $user->email !!}
Password: {!! $password !!}

{!! $text->button !!}: {!! $loginUrl !!}
@if ($text->footer !== '')

{!! $text->footer !!}
@endif
