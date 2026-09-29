<!DOCTYPE html>
<html lang="ru">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Страница недоступна — ИИмба</title>
        <meta name="robots" content="noindex,follow">
        <style>
            body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, sans-serif; }
            main { display: flex; align-items: center; gap: 1rem; color: #4b5563; }
            h1 { margin: 0; padding-right: 1rem; border-right: 1px solid #9ca3af; font-size: 1.25rem; font-weight: 500; }
        </style>
    </head>
    <body>
        <main>
            <h1>@yield('code')</h1>
            <span>@yield('message')</span>
        </main>
    </body>
</html>
