<style>
    /* ===== CSS Variables del convertidor ===== */
    :root {
        --bg:       #f5f5f4;
        --surface:  #ffffff;
        --border:   #e2e2de;
        --text:     #1c1c1a;
        --muted:    #6b6b67;
        --accent:   #1a6b4a;
        --accent-l: #e1f5ee;
        --danger:   #a32d2d;
        --warn-bg:  #faeeda;
        --warn-txt: #633806;
        --mono: 'Cascadia Code', 'Fira Code', 'Consolas', monospace;
    }

    /* ===== Cards ===== */
    .card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 10px;
        padding: 1.5rem;
        margin-bottom: 0;
    }

    /* ===== Formulario ===== */
    .cv-label {
        font-size: 13px;
        color: var(--muted);
        display: block;
        margin-bottom: 5px;
    }

    /* ===== Textareas mono ===== */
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
        box-sizing: border-box;
    }
    textarea.code:focus {
        outline: 2px solid var(--accent);
        outline-offset: 1px;
    }

    /* ===== Botones ===== */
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
        white-space: nowrap;
    }
    .btn:hover   { background: var(--bg); }
    .btn:disabled{ opacity: .4; cursor: not-allowed; }

    .btn-primary {
        background: var(--accent);
        color: #fff;
        border-color: var(--accent);
    }
    .btn-primary:hover { background: #155a3e; }

    /* ===== Layout dos columnas ===== */
    .two-col {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1.5rem;
    }
    @media (max-width: 1100px) {
        .two-col { grid-template-columns: 1fr; }
    }

    /* ===== Selects en fila ===== */
    .meta-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
        margin-bottom: 14px;
    }

    /* ===== Notas de conversión ===== */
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

    /* ===== Acciones resultado ===== */
    .result-actions {
        display: flex;
        gap: 8px;
        margin-top: 10px;
        align-items: center;
        flex-wrap: wrap;
    }
    .provider-info {
        margin-left: auto;
        font-size: 12px;
        color: var(--muted);
    }

    /* ===== Historial ===== */
    .history-list { list-style: none; padding: 0; margin: 0; }
    .history-list li {
        padding: 10px 0;
        border-bottom: 1px solid var(--border);
        font-size: 13px;
    }
    .history-list li:last-child { border-bottom: none; }
    .history-list a { color: var(--accent); text-decoration: none; }
    .history-list a:hover { text-decoration: underline; }
    .history-meta { color: var(--muted); font-size: 11px; margin-top: 2px; }

    /* ===== Spinner ===== */
    .spinner {
        width: 14px;
        height: 14px;
        border: 2px solid rgba(255,255,255,.4);
        border-top-color: #fff;
        border-radius: 50%;
        animation: cv-spin .7s linear infinite;
        display: none;
    }
    @keyframes cv-spin { to { transform: rotate(360deg); } }

    .btn-primary.loading .spinner   { display: block; }
    .btn-primary.loading .btn-label { opacity: .6; }

    /* ===== Provider badge (en-page) ===== */
    #provider-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        padding: 4px 12px;
        border-radius: 999px;
        border: 1px solid var(--border);
        background: #fff7ed;
        color: #a16207;
        white-space: nowrap;
    }
    #provider-badge.online  { background: var(--accent-l); border-color: #5dcaa5; color: #0f6e56; }
    #provider-badge.offline { background: var(--warn-bg);  border-color: #EF9F27; color: var(--warn-txt); }
    .dot {
        width: 8px; height: 8px;
        border-radius: 50%;
        background: currentColor;
        display: inline-block;
        animation: cv-pulse 2s infinite;
    }
    @keyframes cv-pulse { 0%,100%{opacity:1} 50%{opacity:.4} }
</style>
