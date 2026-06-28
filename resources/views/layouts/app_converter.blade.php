<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>NetConverter — @yield('title', 'Conversor de configuraciones')</title>
    {{-- <style>
        *,
        *::before,
        *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        :root {
            --bg: #f5f5f4;
            --surface: #ffffff;
            --border: #e2e2de;
            --text: #1c1c1a;
            --muted: #6b6b67;
            --accent: #1a6b4a;
            --accent-l: #e1f5ee;
            --danger: #a32d2d;
            --warn-bg: #faeeda;
            --warn-txt: #633806;
            --mono: 'Cascadia Code', 'Fira Code', 'Consolas', monospace;
        }

        body {
            font-family: system-ui, -apple-system, sans-serif;
            background: var(--bg);
            color: var(--text);
            font-size: 15px;
            line-height: 1.6;
            min-height: 100vh;
        }

        /* Nav */
        nav {
            background: var(--surface);
            border-bottom: 1px solid var(--border);
            padding: 0 2rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            height: 52px;
        }

        .nav-brand {
            font-weight: 600;
            font-size: 16px;
            color: var(--accent);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .nav-brand span {
            color: var(--muted);
            font-weight: 400;
            font-size: 13px;
        }

        /* Indicador de proveedor */
        #provider-badge {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            padding: 4px 10px;
            border-radius: 99px;
            border: 1px solid var(--border);
            background: var(--bg);
            color: var(--muted);
            transition: all .3s;
        }

        #provider-badge.online {
            background: var(--accent-l);
            border-color: #5DCAA5;
            color: #0F6E56;
        }

        #provider-badge.offline {
            background: var(--warn-bg);
            border-color: #EF9F27;
            color: var(--warn-txt);
        }

        .dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: currentColor;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {

            0%,
            100% {
                opacity: 1
            }

            50% {
                opacity: .4
            }
        }

        /* Main layout */
        main {
            max-width: 1280px;
            margin: 0 auto;
            padding: 2rem;
        }

        /* Cards */
        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 1.5rem;
        }

        /* Formulario */
        label {
            font-size: 13px;
            color: var(--muted);
            display: block;
            margin-bottom: 5px;
        }

        select,
        input[type=text] {
            width: 100%;
            padding: 8px 10px;
            border: 1px solid var(--border);
            border-radius: 6px;
            font-size: 14px;
            background: var(--bg);
            color: var(--text);
        }

        select:focus,
        input:focus {
            outline: 2px solid var(--accent);
            outline-offset: 1px;
        }

        textarea.code {
            width: 100%;
            font-family: var(--mono);
            font-size: 12px;
            line-height: 1.55;
            padding: 12px;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: #fafaf9;
            color: var(--text);
            resize: vertical;
        }

        textarea.code:focus {
            outline: 2px solid var(--accent);
            outline-offset: 1px;
        }

        /* Botones */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 18px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text);
            transition: background .15s;
        }

        .btn:hover {
            background: var(--bg);
        }

        .btn:disabled {
            opacity: .4;
            cursor: not-allowed;
        }

        .btn-primary {
            background: var(--accent);
            color: #fff;
            border-color: var(--accent);
        }

        .btn-primary:hover {
            background: #155a3e;
        }

        /* Layout dos columnas */
        .two-col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }

        @media (max-width: 900px) {
            .two-col {
                grid-template-columns: 1fr;
            }
        }

        /* Selects en fila */
        .meta-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-bottom: 14px;
        }

        /* Notas de conversión */
        .notes-panel {
            margin-top: 14px;
            padding: 12px 16px;
            background: var(--warn-bg);
            border-left: 3px solid #EF9F27;
            border-radius: 0 6px 6px 0;
            font-size: 13px;
            color: var(--warn-txt);
            white-space: pre-wrap;
            display: none;
        }

        /* Footer col result */
        .result-actions {
            display: flex;
            gap: 8px;
            margin-top: 10px;
            align-items: center;
        }

        .provider-info {
            margin-left: auto;
            font-size: 12px;
            color: var(--muted);
        }

        /* Historial sidebar */
        .history-list {
            list-style: none;
        }

        .history-list li {
            padding: 10px 0;
            border-bottom: 1px solid var(--border);
            font-size: 13px;
        }

        .history-list li:last-child {
            border-bottom: none;
        }

        .history-list a {
            color: var(--accent);
            text-decoration: none;
        }

        .history-list a:hover {
            text-decoration: underline;
        }

        .history-meta {
            color: var(--muted);
            font-size: 11px;
            margin-top: 2px;
        }

        /* Spinner */
        .spinner {
            width: 14px;
            height: 14px;
            border: 2px solid rgba(255, 255, 255, .4);
            border-top-color: #fff;
            border-radius: 50%;
            animation: spin .7s linear infinite;
            display: none;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }

        .btn-primary.loading .spinner {
            display: block;
        }

        .btn-primary.loading .btn-label {
            opacity: .6;
        }

        #provider-badge {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            padding: 4px 10px;
            border-radius: 999px;
            border: 1px solid var(--border);
            background: #fff7ed;
            color: #a16207;
            white-space: nowrap;
        }

        .dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #ca8a04;
            display: inline-block;
        }
    </style> --}}

    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    {{-- <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;600&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet"> --}}

    <!-- Tailwind CSS -->
    @vite(['resources/css/app.css'])

    <!-- Wire UI -->
    <wireui:scripts />

    <!-- Flowbite CSS -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/flowbite/2.3.0/flowbite.min.css" rel="stylesheet" />

    <!-- Font Awesome para iconos -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <!--SweetAlert2-->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- Line Awesome -->
    <link rel= "stylesheet" href= "/assets/lineawesome/css/line-awesome.min.css">
    <!-- Remix Icon -->
    <link rel= "stylesheet" href= "/assets/remix-icon/remixicon.css">


    @stack('css')
    <!-- Styles -->
    @livewireStyles



</head>

<body>

    <nav>
        <a class="nav-brand" href="{{ route('admin.home') }}">
            ⬡ NetConverter
            <span>Conversor de configuraciones de red</span>
        </a>
        <!-- Badge + selector de proveedor -->
        <div style="display:flex;align-items:center;gap:10px">

            <div id="provider-badge">
                <span class="dot"></span>
                <span id="provider-label">Verificando...</span>
            </div>

            <select id="provider-select" onchange="setProvider(this.value)"
                style="font-size:12px;padding:4px 8px;border-radius:6px;
                    border:1px solid var(--border);background:var(--bg);
                    color:var(--text);cursor:pointer">
                <option value="auto">⟳ Auto</option>
                <option value="anthropic">☁ API Anthropic</option>
                <option value="ollama">⬡ Ollama local</option>
            </select>

        </div>
    </nav>

    <main>
        @yield('content')
    </main>

    @stack('modals')
    @livewireScripts

    <!-- Flowbite JS -->
    <script src="https://cdn.jsdelivr.net/npm/flowbite@3.1.2/dist/flowbite.min.js"></script>

    {{-- <script src="https://cdnjs.cloudflare.com/ajax/libs/flowbite/2.3.0/flowbite.min.js"></script> --}}

    <!-- Script para los dropdowns -->
    @stack('js')

    <script>
        async function checkProvider() {
            try {
                const r = await fetch('{{ route('admin.provider.status') }}');
                const d = await r.json();
                updateBadge(d);
                // Sincroniza el select con lo que hay en sesión
                if (!d.manual) {
                    document.getElementById('provider-select').value = 'auto';
                }
            } catch {
                document.getElementById('provider-label').textContent = 'Sin conexión';
            }
        }

        async function setProvider(value) {
            try {
                const r = await fetch('{{ route('admin.provider.set') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    body: JSON.stringify({
                        provider: value
                    }),
                });
                const d = await r.json();
                updateBadge(d);
            } catch (err) {
                console.error('Error al cambiar proveedor:', err);
            }
        }

        function updateBadge(d) {
            const badge = document.getElementById('provider-badge');
            const label = document.getElementById('provider-label');
            const manual = d.manual ? ' (manual)' : '';

            if (d.online) {
                badge.className = 'online';
                label.textContent = '☁ API Anthropic' + manual;
            } else {
                badge.className = 'offline';
                label.textContent = '⬡ Ollama local' + manual;
            }
        }

        checkProvider();
        setInterval(checkProvider, 30000);
    </script>

    @yield('scripts')
</body>

</html>
