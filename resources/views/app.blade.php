<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>

        <!-- BEGIN PLERDY CODE -->
        <script data-plerdy_code='1'>
        (function(w,d){
          if(w.__plerdyCode)return;
          w.__plerdyCode=1;
          w._protocol=w.location.protocol=="https:"?"https://":"http://";
          w._site_hash_code="83871340b03d9d1f48c0fd7d3cfc87ea";
          w._suid=84391;
          var s=d.createElement("script");
          s.async=true;
          s.referrerPolicy="strict-origin-when-cross-origin";
          s.src="https://a.plerdy.com/public/js/click/main.js?v="+Math.random();
          d.head.appendChild(s);
        })(window,document);
        </script>
        <!-- END PLERDY CODE -->
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
