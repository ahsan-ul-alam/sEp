<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#0a0e16">
<title>{{ isset($title) ? $title.' · ' : '' }}{{ config('hr.brand') }}</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 48 48'%3E%3Cpath d='M24 2.5 42.6 13.25v21.5L24 45.5 5.4 34.75v-21.5z' fill='%23FBB924'/%3E%3Crect x='15' y='20' width='18' height='16' rx='8' fill='%230A0E16'/%3E%3C/svg%3E">
<script>
    (() => {
        const stored = localStorage.getItem('theme');
        const dark = stored ? stored === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
        document.documentElement.classList.toggle('dark', dark);
    })();
</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
