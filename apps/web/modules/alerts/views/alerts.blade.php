<!doctype html>
<html lang="en">
<body style="margin:0;background:#EEF6EF;padding:24px 12px;font-family:Arial,Helvetica,sans-serif;color:#14281E">
<table role="presentation" width="100%" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:16px" cellpadding="0" cellspacing="0">
<tr><td style="background:#0B3B29;color:#ffffff;padding:18px 24px;border-radius:16px 16px 0 0;font-size:20px;font-weight:bold">{{ $brand }}</td></tr>
<tr><td style="padding:24px">
<h1 style="font-size:24px;margin:0 0 16px">{{ $list->count() === 1 ? 'One thing needs you' : $list->count().' things need you' }}</h1>
@foreach ($list as $one)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 10px;background:{{ $one->tone === 'bad' ? '#FBDDD6' : '#FFEEC2' }};border-radius:12px"><tr><td style="padding:14px 16px;font-size:17px;line-height:1.4"><strong>{{ $one->title }}</strong><br>{{ $one->text }}<br><a href="{{ url($one->href) }}" style="color:#14281E">Open it</a></td></tr></table>
@endforeach
<p style="margin:22px 0 0"><a href="{{ $url }}" style="display:inline-block;background:#12804A;color:#ffffff;padding:14px 22px;border-radius:12px;text-decoration:none;font-weight:bold;font-size:17px">See all</a></p>
<p style="margin:22px 0 0;font-size:14px;color:#47584E">You can choose what you get under Alerts.</p>
</td></tr></table>
</body>
</html>
