@php
$colours = ['good' => '#12804A', 'watch' => '#FFC01F', 'bad' => '#CE3A20', 'none' => '#DCE6DE'];
$words = ['good' => 'Good', 'watch' => 'Watch', 'bad' => 'Needs help', 'none' => 'Too small to compare'];
$much = fn ($amount, $unit) => $unit === 'eggs' ? number_format($amount, 0, ',', ' ').' eggs' : ($amount >= 10000 ? number_format($amount / 1000, 1, ',', ' ').' t' : number_format($amount, 0, ',', ' ').' kg');
$names = array_column($page['measures'], null, 'key');
@endphp
<!doctype html>
<html lang="en">
<head><meta name="viewport" content="width=device-width"><title>{{ $area->name }}</title></head>
<body style="margin:0;background:#EEF6EF;padding:24px 12px;font-family:Arial,Helvetica,sans-serif;color:#14281E">
<table role="presentation" width="100%" style="max-width:640px;margin:0 auto;background:#ffffff;border-radius:16px" cellpadding="0" cellspacing="0">
<tr><td style="background:#0B3B29;color:#ffffff;padding:18px 24px;border-radius:16px 16px 0 0;font-size:17px"><strong style="font-size:20px">{{ $brand }}</strong><br>{{ $every }} in {{ $area->name }}, {{ $day }}</td></tr>
<tr><td style="padding:24px">
<h1 style="font-size:25px;line-height:1.25;margin:0 0 14px">{{ $page['lead'] }}</h1>
@foreach (array_slice($page['points'], 1, 3) as $one)
<p style="margin:0 0 8px;font-size:17px;line-height:1.4"><strong>{{ $one['title'] }}</strong> {{ $one['text'] }}</p>
@endforeach
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0;background:#EEF6EF;border-radius:12px"><tr>
@foreach (['farmers' => 'Farmers', 'new_week' => 'New in 7 days', 'officers' => 'Field officers'] as $key => $name)
<td style="padding:12px 10px;text-align:center;font-size:15px"><strong style="font-size:23px">{{ isset($page['numbers'][$key]) ? number_format($page['numbers'][$key], 0, ',', ' ') : '–' }}</strong><br>{{ $name }}</td>
@endforeach
</tr></table>
@if ($page['plans'] !== [])
<h2 style="font-size:19px;margin:22px 0 8px">The plan</h2>
@foreach (array_slice($page['plans'], 0, 5) as $one)
@php $whole = max($one['amount'], $one['came'] + $one['comes'], 1); @endphp
<p style="margin:0 0 5px;font-size:16px;line-height:1.4"><strong>{{ $one['name'] }}: {{ $one['part'] }}%.</strong> {{ $much($one['came'], $one['unit']) }} came, {{ $much($one['comes'], $one['unit']) }} comes, the plan is {{ $much($one['amount'], $one['unit']) }}</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 12px;background:#DCE6DE"><tr><td width="{{ (int) round($one['came'] / $whole * 100) }}%" style="background:#12804A;height:10px;font-size:0">&nbsp;</td><td width="{{ (int) round($one['comes'] / $whole * 100) }}%" style="background:#FFC01F;height:10px;font-size:0">&nbsp;</td><td style="font-size:0">&nbsp;</td></tr></table>
@endforeach
@endif
<h2 style="font-size:19px;margin:22px 0 8px">How we work</h2>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:16px">
@foreach ($page['values'] as $one)
<tr><td style="padding:7px 0;border-bottom:1px solid #DCE6DE"><span style="display:inline-block;width:12px;height:12px;border-radius:6px;background:{{ $colours[$one['state']] }}"></span>&nbsp; {{ $names[$one['key']]['name'] }}</td><td style="padding:7px 0;border-bottom:1px solid #DCE6DE;text-align:right;white-space:nowrap"><strong>{{ $one['value'] === null ? '–' : $one['value'].'%' }}</strong> of {{ $names[$one['key']]['goal'] }}%</td></tr>
@endforeach
</table>
@if ($page['children'] !== [])
<h2 style="font-size:19px;margin:22px 0 8px">Who needs help first</h2>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:16px">
@foreach (array_slice($page['children'], 0, 8) as $one)
<tr><td style="padding:7px 0;border-bottom:1px solid #DCE6DE"><strong>{{ $one['name'] }}</strong></td><td style="padding:7px 0;border-bottom:1px solid #DCE6DE;text-align:right"><span style="display:inline-block;width:12px;height:12px;border-radius:6px;background:{{ $colours[$one['state']] }}"></span>&nbsp; {{ $words[$one['state']] }}</td></tr>
@endforeach
</table>
@endif
<p style="margin:24px 0 0"><a href="{{ $url }}" style="display:inline-block;background:#12804A;color:#ffffff;padding:14px 22px;border-radius:12px;text-decoration:none;font-weight:bold;font-size:17px">Open {{ $area->name }}</a></p>
<p style="margin:22px 0 0;font-size:14px;line-height:1.5;color:#47584E">For {{ $person->name }}. Added up from the wards. No farmer is named here. You can stop this letter under Reports.</p>
</td></tr></table>
</body>
</html>
