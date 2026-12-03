<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
</head>
<body>
{{-- Mail clients block data: images: pasted images go out as inline (cid:) parts. $message only exists when sending. --}}
{!! isset($message) ? \App\Services\Email\InlineImages::embed($body, $message) : $body !!}
</body>
</html>
