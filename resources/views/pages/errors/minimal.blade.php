<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    {{-- Inline styles only, so the page works even if the build or database is broken --}}
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
            background: #f9fafb; color: #1f2937; font-family: system-ui, sans-serif; text-align: center; }
        main { padding: 24px; }
        h1 { margin: 0; font-size: 72px; color: #465fff; }
        p { margin: 8px 0 24px; font-size: 18px; }
        a { display: inline-block; padding: 12px 20px; border-radius: 8px;
            background: #465fff; color: #fff; text-decoration: none; }
    </style>
</head>

<body>
<main>
    <h1>@yield('code')</h1>
    <p>@yield('message')</p>
    <a href="{{ url('/') }}">Back to home</a>
</main>
</body>

</html>
