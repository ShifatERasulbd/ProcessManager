{{--
    Paragraphs of an email's text from its template (EmailText::paragraphs()),
    escaped, with their links. `note`: the small grey closing note.
--}}
@foreach ($paragraphs as $paragraph)
@if ($note ?? false)
<p style="margin:0 0 {{ $loop->last ? '0' : '8px' }}; font-size:13px; line-height:1.6; color:#64748b;">{{ \App\Services\EmailTemplates\EmailText::html($paragraph) }}</p>
@else
<p style="margin:0 0 {{ $loop->last ? '20px' : '16px' }}; font-size:15px; line-height:1.6;">{{ \App\Services\EmailTemplates\EmailText::html($paragraph) }}</p>
@endif
@endforeach
