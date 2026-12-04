@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ asset('images/brand/avanti-logo-email.png') }}" class="logo" width="160" height="51" alt="{{ trim(strip_tags((string) $slot)) }}">
</a>
</td>
</tr>
