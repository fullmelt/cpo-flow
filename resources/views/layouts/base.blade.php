<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('titulo', 'CPO Flow')</title>
<link rel="icon" href="{{ asset('favicon.ico') }}">
<meta name="theme-color" content="#F2F5F8">
<script src="{{ asset('js/tema.js') }}?v={{ filemtime(public_path('js/tema.js')) }}"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Atkinson+Hyperlegible:wght@400;700&family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&family=IBM+Plex+Mono:wght@500;600&display=swap">
<link rel="stylesheet" href="{{ asset('css/cpo.css') }}?v={{ filemtime(public_path('css/cpo.css')) }}">
</head>
<body class="@yield('classe-body')">
@yield('conteudo')
@stack('scripts')
</body>
</html>
