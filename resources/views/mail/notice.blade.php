{{--
    Every mail uses this through MailMessage::markdown('mail.notice', [...]).
    On top of ->greeting(), ->line() and ->action() it takes:

     - hero:      ['tone', 'label', 'title', 'eyebrow'?]
     - quote:     a person's own words, with quoteLabel above them
     - preheader: the line an inbox shows after the subject
     - reason:    the footer's "why you got this" line
     - stopUrl:   where to switch these mails off
--}}
<x-mail::message :preheader="$preheader ?? null" :reason="$reason ?? null" :stop-url="$stopUrl ?? null">
@isset($hero)
<x-mail::hero :tone="$hero['tone']" :label="$hero['label']" :title="$hero['title']" :eyebrow="$hero['eyebrow'] ?? null" />

@endisset
@if (! empty($greeting))
{{ $greeting }}

@endif
@foreach ($introLines as $line)
{{ $line }}

@endforeach
@isset($quote)
<x-mail::quote :label="$quoteLabel ?? null">{{ $quote }}</x-mail::quote>

@endisset
@isset($actionText)
<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>

@endisset
@foreach ($outroLines as $line)
{{ $line }}

@endforeach
<p class="signoff">{{ trans('mail.signoff') }}<br>
<strong>{{ config('app.name') }}</strong></p>

@isset($actionText)
<x-slot:subcopy>
{{ trans('mail.button_trouble') }}<br>
<span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
