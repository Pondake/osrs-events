{{-- `reason` goes in as HTML: the footer is Markdown and a host-typed title in it must not become a link. --}}
@props(['preheader' => null, 'reason' => null, 'stopUrl' => null])
<x-mail::layout :preheader="$preheader">
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ config('app.name') }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
@if (filled($reason))
<p>{{ $reason }}@if (filled($stopUrl)) <a href="{{ $stopUrl }}">{{ trans('mail.stop_event_emails') }}</a>@endif</p>

@endif
{{ trans('mail.footer_tagline') }} [{{ preg_replace('#^https?://#', '', config('app.url')) }}]({{ config('app.url') }})

{{ trans('mail.footer_jagex') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
