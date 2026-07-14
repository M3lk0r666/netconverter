<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NetConverter — Plataforma Inteligente de Conversión de Configuraciones de Red</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        :root {
            --blue:       #2563eb;
            --blue-mid:   #3b82f6;
            --blue-light: #eff6ff;
            --blue-soft:  #dbeafe;
            --green:      #059669;
            --green-soft: #d1fae5;
            --amber:      #d97706;
            --amber-soft: #fef3c7;
            --slate-900:  #0f172a;
            --slate-700:  #334155;
            --slate-500:  #64748b;
            --slate-400:  #94a3b8;
            --slate-200:  #e2e8f0;
            --slate-100:  #f1f5f9;
            --slate-50:   #f8fafc;
            --white:      #ffffff;
            --border:     #e2e8f0;
        }
        html { scroll-behavior: smooth; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: var(--white); color: var(--slate-900); line-height: 1.6; overflow-x: hidden; }

        /* NAVBAR */
        .navbar { position: sticky; top: 0; z-index: 100; background: rgba(255,255,255,.95); backdrop-filter: blur(12px); border-bottom: 1px solid var(--border); padding: 0 40px; height: 64px; display: flex; align-items: center; justify-content: space-between; }
        .navbar-brand { display: flex; align-items: center; gap: 10px; text-decoration: none; }
        .navbar-logo-icon { width: 36px; height: 36px; background: var(--blue); border-radius: 9px; display: flex; align-items: center; justify-content: center; font-size: 17px; }
        .navbar-brand-text { font-size: 18px; font-weight: 800; color: var(--slate-900); letter-spacing: -.4px; }
        .navbar-brand-text span { color: var(--blue); }
        .navbar-actions { display: flex; align-items: center; gap: 10px; }

        /* BUTTONS */
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 20px; border-radius: 8px; font-size: 14px; font-weight: 600; text-decoration: none; cursor: pointer; border: none; transition: all .15s ease; white-space: nowrap; }
        .btn-ghost { color: var(--slate-700); background: transparent; border: 1px solid var(--border); }
        .btn-ghost:hover { background: var(--slate-50); border-color: var(--slate-400); }
        .btn-primary { background: var(--blue); color: var(--white); box-shadow: 0 1px 3px rgba(37,99,235,.25); }
        .btn-primary:hover { background: #1d4ed8; transform: translateY(-1px); box-shadow: 0 4px 12px rgba(37,99,235,.3); }
        .btn-lg { padding: 13px 30px; font-size: 15px; border-radius: 10px; }
        .btn-outline-lg { padding: 12px 30px; font-size: 15px; border-radius: 10px; background: var(--white); color: var(--slate-700); border: 1.5px solid var(--border); text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; transition: all .15s ease; }
        .btn-outline-lg:hover { border-color: var(--blue); color: var(--blue); background: var(--blue-light); }

        /* HERO */
        .hero { background: linear-gradient(160deg, #f8fafc 0%, #eff6ff 50%, #f0fdf4 100%); padding: 90px 40px 70px; text-align: center; position: relative; overflow: hidden; }
        .hero::before { content: ''; position: absolute; top: -120px; left: 50%; transform: translateX(-50%); width: 900px; height: 500px; background: radial-gradient(ellipse, rgba(37,99,235,.07) 0%, transparent 70%); pointer-events: none; }
        .hero-badge { display: inline-flex; align-items: center; gap: 6px; background: var(--blue-light); border: 1px solid var(--blue-soft); color: var(--blue); font-size: 12px; font-weight: 700; padding: 5px 14px; border-radius: 999px; margin-bottom: 28px; letter-spacing: .5px; text-transform: uppercase; }
        .hero h1 { font-size: clamp(36px, 5.5vw, 64px); font-weight: 800; letter-spacing: -2px; line-height: 1.08; max-width: 820px; margin: 0 auto 22px; color: var(--slate-900); }
        .hero h1 .accent { color: var(--blue); }
        .hero p { font-size: clamp(15px, 1.8vw, 18px); color: var(--slate-500); max-width: 560px; margin: 0 auto 44px; line-height: 1.75; }
        .hero-cta { display: flex; gap: 12px; flex-wrap: wrap; justify-content: center; margin-bottom: 52px; }
        .hero-vendors { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; justify-content: center; }
        .hero-vendors-label { font-size: 12px; color: var(--slate-400); text-transform: uppercase; letter-spacing: .8px; }
        .vendor-chip { font-size: 12px; font-weight: 600; padding: 4px 12px; border-radius: 6px; background: var(--white); border: 1px solid var(--border); color: var(--slate-700); box-shadow: 0 1px 2px rgba(0,0,0,.04); }

        /* STATS */
        .stats-bar { background: var(--white); border-top: 1px solid var(--border); border-bottom: 1px solid var(--border); padding: 36px 40px; display: flex; justify-content: center; flex-wrap: wrap; gap: 0; }
        .stat { text-align: center; padding: 0 48px; border-right: 1px solid var(--border); }
        .stat:last-child { border-right: none; }
        .stat-value { font-size: 34px; font-weight: 800; color: var(--slate-900); letter-spacing: -1px; }
        .stat-value span { color: var(--blue); }
        .stat-label { font-size: 12px; color: var(--slate-400); margin-top: 3px; text-transform: uppercase; letter-spacing: .5px; }

        /* SECTION */
        .section { padding: 80px 40px; max-width: 1180px; margin: 0 auto; }
        .section-alt { background: var(--slate-50); border-top: 1px solid var(--border); border-bottom: 1px solid var(--border); }
        .section-tag { font-size: 12px; font-weight: 700; color: var(--blue); text-transform: uppercase; letter-spacing: 1.2px; margin-bottom: 10px; }
        .section-title { font-size: clamp(24px, 3.2vw, 36px); font-weight: 800; letter-spacing: -.8px; line-height: 1.2; margin-bottom: 14px; color: var(--slate-900); }
        .section-subtitle { font-size: 15px; color: var(--slate-500); max-width: 540px; line-height: 1.75; }
        .section-center { text-align: center; }
        .section-center .section-subtitle { margin: 0 auto; }

        /* HOW IT WORKS */
        .how-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0; margin-top: 56px; }
        .how-step { text-align: center; padding: 32px 20px; position: relative; }
        .how-step:not(:last-child)::after { content: '→'; position: absolute; right: -6px; top: 46px; font-size: 18px; color: var(--slate-200); }
        .how-icon { width: 60px; height: 60px; border-radius: 16px; background: var(--blue-light); border: 1px solid var(--blue-soft); display: flex; align-items: center; justify-content: center; font-size: 26px; margin: 0 auto 16px; }
        .how-num { font-size: 11px; font-weight: 700; color: var(--blue); text-transform: uppercase; letter-spacing: .8px; margin-bottom: 6px; }
        .how-title { font-size: 15px; font-weight: 700; color: var(--slate-900); margin-bottom: 8px; }
        .how-desc { font-size: 13px; color: var(--slate-500); line-height: 1.65; }

        /* FEATURES */
        .features-layout { display: grid; grid-template-columns: 1fr 1fr; gap: 56px; align-items: center; margin-top: 56px; }
        .features-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .feature-card { background: var(--white); border: 1px solid var(--border); border-radius: 12px; padding: 20px; transition: all .2s; box-shadow: 0 1px 3px rgba(0,0,0,.04); }
        .feature-card:hover { border-color: #bfdbfe; box-shadow: 0 4px 12px rgba(37,99,235,.08); transform: translateY(-1px); }
        .feature-icon { font-size: 22px; margin-bottom: 10px; }
        .feature-title { font-size: 13px; font-weight: 700; color: var(--slate-900); margin-bottom: 5px; }
        .feature-desc { font-size: 12px; color: var(--slate-500); line-height: 1.55; }
        .features-visual { background: var(--slate-900); border: 1px solid #1e293b; border-radius: 14px; padding: 24px; font-family: 'Courier New', monospace; font-size: 12px; overflow: hidden; box-shadow: 0 20px 60px rgba(0,0,0,.15); }
        .fv-header { display: flex; align-items: center; gap: 7px; margin-bottom: 18px; padding-bottom: 14px; border-bottom: 1px solid rgba(255,255,255,.07); }
        .fv-dot { width: 10px; height: 10px; border-radius: 50%; }
        .fv-title { font-size: 12px; color: #64748b; margin-left: 4px; font-family: sans-serif; }
        .fv-label { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; margin-bottom: 8px; }
        .fv-cisco { color: #f59e0b; }
        .fv-exos  { color: #34d399; }
        .fv-arrow { text-align: center; padding: 10px 0; color: #60a5fa; font-size: 13px; font-family: sans-serif; font-weight: 700; }
        .fv-code { color: #94a3b8; line-height: 1.75; }
        .fv-comment { color: #475569; }
        .fv-cmd { color: #e2e8f0; }
        .fv-kw { color: #93c5fd; }

        /* VENDORS */
        .vendors-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 12px; margin-top: 48px; }
        .vendor-card { background: var(--white); border: 1px solid var(--border); border-radius: 12px; padding: 22px 18px; text-align: center; transition: all .2s; box-shadow: 0 1px 3px rgba(0,0,0,.04); }
        .vendor-card:hover { border-color: #bfdbfe; box-shadow: 0 4px 14px rgba(37,99,235,.1); transform: translateY(-2px); }
        .vendor-card.target { border-color: #6ee7b7; background: #f0fdf4; }
        .vendor-logo { font-size: 28px; margin-bottom: 10px; }
        .vendor-name { font-size: 13px; font-weight: 700; color: var(--slate-900); }
        .vendor-os { font-size: 11px; color: var(--slate-400); margin-top: 3px; }
        .vendor-badge { display: inline-block; font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 4px; margin-top: 8px; text-transform: uppercase; letter-spacing: .5px; }
        .badge-origin { background: var(--blue-light); color: var(--blue); }
        .badge-target { background: var(--green-soft); color: var(--green); }

        /* AI */
        .ai-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 48px; }
        .ai-card { background: var(--white); border: 1px solid var(--border); border-radius: 14px; padding: 28px; box-shadow: 0 1px 3px rgba(0,0,0,.04); }
        .ai-card-icon { font-size: 34px; margin-bottom: 14px; }
        .ai-card-title { font-size: 16px; font-weight: 700; margin-bottom: 8px; color: var(--slate-900); }
        .ai-card-subtitle { font-size: 13px; color: var(--slate-500); margin-bottom: 16px; line-height: 1.65; }
        .ai-pill { display: inline-flex; align-items: center; font-size: 12px; font-weight: 600; padding: 3px 10px; border-radius: 6px; margin: 3px 3px 0 0; }
        .ai-pill-blue { background: var(--blue-light); color: var(--blue); border: 1px solid var(--blue-soft); }
        .ai-pill-green { background: var(--green-soft); color: var(--green); border: 1px solid #a7f3d0; }

        /* CTA */
        .cta-section { background: linear-gradient(135deg, #eff6ff 0%, #f0fdf4 100%); border-top: 1px solid var(--border); text-align: center; padding: 90px 40px; }
        .cta-section h2 { font-size: clamp(26px, 3.5vw, 40px); font-weight: 800; letter-spacing: -1px; margin-bottom: 14px; color: var(--slate-900); }
        .cta-section p { font-size: 15px; color: var(--slate-500); margin-bottom: 36px; max-width: 440px; margin-left: auto; margin-right: auto; }
        .cta-buttons { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }

        /* FOOTER */
        footer { background: var(--slate-50); border-top: 1px solid var(--border); padding: 26px 40px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
        footer .brand { font-size: 14px; font-weight: 800; color: var(--slate-700); }
        footer .brand span { color: var(--blue); }

        @media (max-width: 900px) {
            .how-grid { grid-template-columns: 1fr 1fr; }
            .features-layout { grid-template-columns: 1fr; }
            .features-visual { display: none; }
            .ai-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 600px) {
            .how-grid { grid-template-columns: 1fr; }
            .stat { border-right: none; padding: 12px 20px; }
            footer { flex-direction: column; text-align: center; }
        }
    </style>
</head>
<body>

<!-- NAVBAR -->
<nav class="navbar">
    <a href="/" class="navbar-brand">
        <div class="navbar-logo-icon">⚡</div>
        <span class="navbar-brand-text">Net<span>Converter</span></span>
    </a>
    <div class="navbar-actions">
        <a href="{{ route('login') }}" class="btn btn-ghost">Iniciar Sesión</a>
        @if (Route::has('register'))
        <a href="{{ route('register') }}" class="btn btn-primary">Crear Cuenta</a>
        @endif
    </div>
</nav>

<!-- HERO -->
<section class="hero">
    <div class="hero-badge">⚡ Plataforma Inteligente de Redes</div>
    <h1>Convierte configuraciones de red<br><span class="accent">entre fabricantes, en segundos</span></h1>
    <p>Analiza, comprende y transforma configuraciones de Cisco, Huawei y Extreme a EXOS usando Inteligencia Artificial. Sin errores manuales. Sin perder funcionalidades críticas.</p>
    <div class="hero-cta">
        @if (Route::has('register'))
        <a href="{{ route('register') }}" class="btn btn-primary btn-lg">🚀 Comenzar gratis</a>
        @endif
        <a href="{{ route('login') }}" class="btn-outline-lg">Iniciar Sesión →</a>
    </div>
    <div class="hero-vendors">
        <span class="hero-vendors-label">Soporta:</span>
        <span class="vendor-chip">Cisco IOS</span>
        <span class="vendor-chip">Cisco IOS-XE</span>
        <span class="vendor-chip">Cisco NX-OS</span>
        <span class="vendor-chip">Huawei VRP</span>
        <span class="vendor-chip">Extreme EXOS</span>
        <span class="vendor-chip">Extreme VOSS</span>
    </div>
</section>

<!-- STATS -->
<div class="stats-bar">
    <div class="stat"><div class="stat-value">6<span>+</span></div><div class="stat-label">Fabricantes origen</div></div>
    <div class="stat"><div class="stat-value">~<span>90%</span></div><div class="stat-label">Reducción tiempo migración</div></div>
    <div class="stat"><div class="stat-value">L2<span>/</span>L3</div><div class="stat-label">Cobertura de capas</div></div>
    <div class="stat"><div class="stat-value">0</div><div class="stat-label">Comandos inventados</div></div>
</div>

<!-- HOW IT WORKS -->
<div class="section-alt">
<div class="section">
    <div class="section-center">
        <div class="section-tag">Cómo funciona</div>
        <h2 class="section-title">Del archivo de configuración a EXOS<br>en cuatro pasos</h2>
        <p class="section-subtitle">Pipeline que combina parsing determinístico, modelo de datos normalizado e IA para garantizar conversiones precisas y trazables.</p>
    </div>
    <div class="how-grid">
        <div class="how-step">
            <div class="how-icon">📄</div>
            <div class="how-num">Paso 01</div>
            <div class="how-title">Carga el archivo</div>
            <div class="how-desc">Sube el .cfg, .txt o .log del equipo origen. La plataforma detecta automáticamente el fabricante y el SO.</div>
        </div>
        <div class="how-step">
            <div class="how-icon">🔍</div>
            <div class="how-num">Paso 02</div>
            <div class="how-title">Análisis inteligente</div>
            <div class="how-desc">El parser extrae VLANs, interfaces, troncales, protocolos y servicios hacia un modelo normalizado.</div>
        </div>
        <div class="how-step">
            <div class="how-icon">🤖</div>
            <div class="how-num">Paso 03</div>
            <div class="how-title">Motor IA</div>
            <div class="how-desc">La IA interpreta la intención funcional y genera los comandos EXOS equivalentes según mejores prácticas.</div>
        </div>
        <div class="how-step">
            <div class="how-icon">✅</div>
            <div class="how-num">Paso 04</div>
            <div class="how-title">Configuración lista</div>
            <div class="how-desc">Descarga la configuración EXOS validada con notas de advertencia, historial y documentación técnica.</div>
        </div>
    </div>
</div>
</div>

<!-- FEATURES -->
<div class="section">
    <div class="section-tag">Funcionalidades</div>
    <div class="features-layout">
        <div>
            <h2 class="section-title">Todo lo que necesitas<br>para una migración exitosa</h2>
            <p class="section-subtitle" style="margin-bottom:32px">Desde la radiografía del equipo hasta la detección de riesgos y generación de documentación técnica automática.</p>
            <div class="features-grid">
                <div class="feature-card">
                    <div class="feature-icon">🏷️</div>
                    <div class="feature-title">Detección de fabricante</div>
                    <div class="feature-desc">Identifica automáticamente Cisco, Huawei y Extreme con SO y modelo del dispositivo.</div>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">🗂️</div>
                    <div class="feature-title">Clasificación de rol</div>
                    <div class="feature-desc">Core, distribución, acceso, border, spine, leaf — detectado sin intervención manual.</div>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">🔬</div>
                    <div class="feature-title">Radiografía del equipo</div>
                    <div class="feature-desc">VLANs, troncales, LACP, STP, OSPF, BGP, ACLs y servicios en un vistazo.</div>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">⚠️</div>
                    <div class="feature-title">Detección de riesgos</div>
                    <div class="feature-desc">VLANs sin uso, interfaces huérfanas, ACLs obsoletas y configuraciones inseguras.</div>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">📋</div>
                    <div class="feature-title">Documentación auto</div>
                    <div class="feature-desc">Genera HLD, LLD, inventario y reporte técnico de conversión automáticamente.</div>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">📜</div>
                    <div class="feature-title">Historial completo</div>
                    <div class="feature-desc">Trazabilidad de cada conversión con origen, destino, estado y diferencias.</div>
                </div>
            </div>
        </div>
        <div class="features-visual">
            <div class="fv-header">
                <div class="fv-dot" style="background:#ef4444"></div>
                <div class="fv-dot" style="background:#f59e0b"></div>
                <div class="fv-dot" style="background:#22c55e"></div>
                <span class="fv-title">netconverter — conversión</span>
            </div>
            <div class="fv-label fv-cisco">■ ORIGEN: Cisco IOS</div>
            <div class="fv-code">
                <span class="fv-comment">! VLAN Configuration</span><br>
                <span class="fv-cmd">vlan 100</span><br>
                <span class="fv-cmd">&nbsp;name USUARIOS</span><br>
                <span class="fv-cmd">interface GigabitEthernet1/0/1</span><br>
                <span class="fv-cmd">&nbsp;switchport mode trunk</span><br>
                <span class="fv-cmd">&nbsp;switchport trunk allowed vlan 100,200</span><br>
                <span class="fv-cmd">interface GigabitEthernet1/0/24</span><br>
                <span class="fv-cmd">&nbsp;switchport mode access</span><br>
                <span class="fv-cmd">&nbsp;switchport access vlan 100</span><br>
                <span class="fv-cmd">router ospf 1</span><br>
                <span class="fv-cmd">&nbsp;network 10.0.0.0 0.0.0.255 area 0</span>
            </div>
            <div class="fv-arrow">⚡ Analizando intención funcional...</div>
            <div class="fv-label fv-exos">■ DESTINO: Extreme EXOS</div>
            <div class="fv-code">
                <span class="fv-comment"># Module vlan</span><br>
                <span class="fv-kw">create vlan</span> <span class="fv-cmd">"USUARIOS" tag 100</span><br>
                <span class="fv-kw">configure vlan</span> <span class="fv-cmd">"USUARIOS" add ports 1 tagged</span><br>
                <span class="fv-kw">configure vlan</span> <span class="fv-cmd">"USUARIOS" add ports 24 untagged</span><br>
                <span class="fv-comment"># Module ospf</span><br>
                <span class="fv-kw">enable ospf</span><br>
                <span class="fv-kw">configure ospf</span> <span class="fv-cmd">add vlan "USUARIOS" area 0.0.0.0</span>
            </div>
        </div>
    </div>
</div>

<!-- VENDORS -->
<div class="section-alt">
<div class="section">
    <div class="section-center">
        <div class="section-tag">Fabricantes soportados</div>
        <h2 class="section-title">Origen multivendor,<br>destino Extreme EXOS</h2>
        <p class="section-subtitle">Soportamos los principales sistemas operativos de red del mercado como origen, con Extreme EXOS como plataforma destino prioritaria.</p>
    </div>
    <div class="vendors-grid">
        <div class="vendor-card">
            <div class="vendor-logo">🔵</div>
            <div class="vendor-name">Cisco IOS</div>
            <div class="vendor-os">IOS Classic</div>
            <span class="vendor-badge badge-origin">Origen</span>
        </div>
        <div class="vendor-card">
            <div class="vendor-logo">🔵</div>
            <div class="vendor-name">Cisco IOS-XE</div>
            <div class="vendor-os">IOS-XE / Catalyst</div>
            <span class="vendor-badge badge-origin">Origen</span>
        </div>
        <div class="vendor-card">
            <div class="vendor-logo">🔵</div>
            <div class="vendor-name">Cisco NX-OS</div>
            <div class="vendor-os">Nexus</div>
            <span class="vendor-badge badge-origin">Origen</span>
        </div>
        <div class="vendor-card">
            <div class="vendor-logo">🔴</div>
            <div class="vendor-name">Huawei VRP</div>
            <div class="vendor-os">VRP</div>
            <span class="vendor-badge badge-origin">Origen</span>
        </div>
        <div class="vendor-card">
            <div class="vendor-logo">🟣</div>
            <div class="vendor-name">Extreme EXOS</div>
            <div class="vendor-os">EXOS</div>
            <span class="vendor-badge badge-origin">Origen</span>
        </div>
        <div class="vendor-card">
            <div class="vendor-logo">🟣</div>
            <div class="vendor-name">Extreme VOSS</div>
            <div class="vendor-os">VOSS / Fabric</div>
            <span class="vendor-badge badge-origin">Origen</span>
        </div>
        <div class="vendor-card target">
            <div class="vendor-logo">🟢</div>
            <div class="vendor-name">Extreme EXOS</div>
            <div class="vendor-os">X450 · X460 · X670 · X870</div>
            <span class="vendor-badge badge-target">⭐ Destino principal</span>
        </div>
    </div>
</div>
</div>

<!-- AI ENGINE -->
<div class="section">
    <div class="section-center">
        <div class="section-tag">Motor de IA</div>
        <h2 class="section-title">Online u offline,<br>siempre inteligente</h2>
        <p class="section-subtitle">La plataforma detecta automáticamente la conectividad y elige el mejor proveedor de IA. Sin configuración manual.</p>
    </div>
    <div class="ai-grid">
        <div class="ai-card">
            <div class="ai-card-icon">☁️</div>
            <div class="ai-card-title">Modo Online — Anthropic Claude</div>
            <div class="ai-card-subtitle">Con conexión a internet usa Claude Sonnet para conversiones de máxima precisión y contexto ampliado.</div>
            <span class="ai-pill ai-pill-blue">Claude Sonnet</span>
            <span class="ai-pill ai-pill-blue">Auto-activado</span>
        </div>
        <div class="ai-card">
            <div class="ai-card-icon">🖥️</div>
            <div class="ai-card-title">Modo Offline — Ollama Local</div>
            <div class="ai-card-subtitle">Sin internet activa Ollama con modelos locales. Los datos nunca salen de tu infraestructura.</div>
            <span class="ai-pill ai-pill-green">Qwen 2.5 Coder</span>
            <span class="ai-pill ai-pill-green">DeepSeek</span>
            <span class="ai-pill ai-pill-green">Llama 3</span>
        </div>
    </div>
</div>

<!-- CTA FINAL -->
<div class="cta-section">
    <h2>¿Listo para acelerar tus migraciones de red?</h2>
    <p>Empieza ahora y convierte tu primera configuración en menos de 2 minutos.</p>
    <div class="cta-buttons">
        @if (Route::has('register'))
        <a href="{{ route('register') }}" class="btn btn-primary btn-lg">🚀 Crear cuenta gratis</a>
        @endif
        <a href="{{ route('login') }}" class="btn-outline-lg">Iniciar Sesión →</a>
    </div>
</div>

<!-- FOOTER -->
<footer>
    <div class="brand">Net<span>Converter</span></div>
    <p style="font-size:12px;color:var(--slate-400)">Plataforma inteligente de conversión de configuraciones de red multivendor</p>
    <p style="font-size:12px;color:var(--slate-400)">© {{ date('Y') }} NetConverter</p>
</footer>

</body>
</html>
