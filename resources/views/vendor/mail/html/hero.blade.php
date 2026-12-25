{{-- Plain HTML, not Markdown: a host-typed title with * or [ in it must arrive as typed. --}}
@props(['tone' => 'account', 'label', 'title', 'eyebrow' => null])
<table class="hero" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="hero-cell">
<span class="status status-{{ $tone }}">{{ $label }}</span>
@if (filled($eyebrow))
<p class="eyebrow">{{ $eyebrow }}</p>
@endif
<h1 class="hero-title">{{ $title }}</h1>
</td>
</tr>
</table>
