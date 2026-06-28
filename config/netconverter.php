<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Anthropic API
    |--------------------------------------------------------------------------
    */
    'anthropic_api_key' => env('ANTHROPIC_API_KEY'),
    'anthropic_model'   => env('ANTHROPIC_MODEL', 'claude-sonnet-4-20250514'),

    /*
    |--------------------------------------------------------------------------
    | Ollama (LLM local)
    |--------------------------------------------------------------------------
    */
    'ollama_base_url'       => env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434'),
    'ollama_model'          => env('OLLAMA_MODEL', 'qwen2.5-coder:14b'),

    /*
    |--------------------------------------------------------------------------
    | Ollama Embeddings
    |--------------------------------------------------------------------------
    | Modelo dedicado para generación de embeddings (distinto al modelo LLM).
    | Dejar vacío para usar el fallback feature-vector (sin Ollama).
    |
    | Modelos recomendados:
    |   nomic-embed-text   → 768 dim  (ligero, muy bueno para código/config)
    |   mxbai-embed-large  → 1024 dim (más preciso, más pesado)
    |
    | Instalación:
    |   ollama pull nomic-embed-text
    */
    'ollama_embedding_model' => env('OLLAMA_EMBEDDING_MODEL', 'nomic-embed-text'),

    /*
    |--------------------------------------------------------------------------
    | RAG (Retrieval Augmented Generation)
    |--------------------------------------------------------------------------
    */
    'rag_top_k'               => (int) env('RAG_TOP_K', 3),
    'rag_min_score'           => (float) env('RAG_MIN_SCORE', 0.15),
    'rag_include_unvalidated' => (bool) env('RAG_INCLUDE_UNVALIDATED', false),

    /*
    |--------------------------------------------------------------------------
    | Detección de conectividad
    |--------------------------------------------------------------------------
    | Se hace un socket TCP al host:puerto indicado. Si responde en menos de
    | $timeout segundos, se considera que hay internet.
    */
    'connectivity_host'    => env('CONNECTIVITY_CHECK_HOST', '8.8.8.8'),
    'connectivity_timeout' => (int) env('CONNECTIVITY_CHECK_TIMEOUT', 3),

];
