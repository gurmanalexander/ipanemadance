@php
    // Заголовок нужен уже в HTML: мессенджеры показывают по нему присланную ссылку и не выполняют JS. Дальше его меняет Inertia.
    $title = $page['component'] === 'Calendar' ? 'Запись: '.$page['props']['calendar']['title'] : 'Окошко — онлайн-запись клиентов';
@endphp
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ffffff">
    <title>{{ $title }}</title>
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $page['component'] === 'Calendar' ? 'Выберите удобное время и запишитесь онлайн.' : 'Настройте расписание, отправьте ссылку — клиенты запишутся сами.' }}">
    <meta property="og:site_name" content="Окошко">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @vite('resources/js/app.ts')
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
