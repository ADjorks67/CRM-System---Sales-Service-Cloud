<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        body{margin:0;background:#f4f6f4;font-family:Arial,sans-serif}
        .bar{max-width:760px;margin:0 auto;padding:16px;display:flex;gap:8px;justify-content:flex-end}
        .bar button,.bar a{border:1px solid #DCE5DE;background:#fff;border-radius:10px;padding:10px 16px;font:600 14px Arial,sans-serif;cursor:pointer;color:#1D2420;text-decoration:none}
        main{max-width:760px;margin:0 auto;padding:0 16px 48px}
        @media print{.bar{display:none}main{padding:0}}
    </style>
</head>
<body>
    <div class="bar">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
    </div>
    <main>{!! $documentHtml !!}</main>
</body>
</html>
