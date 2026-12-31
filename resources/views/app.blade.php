<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Eneba Demo · Games and digital keys</title>
    @viteReactRefresh
    @vite('resources/js/app.tsx')
</head>
<body>
    <div id="root" data-authenticated="{{ auth()->check() ? 1 : 0 }}"></div>
</body>
</html>
