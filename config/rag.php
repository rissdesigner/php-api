<?php

return [

    // Indexes notes, events and PDF attachments when they change. phpunit.xml turns it off so tests never call the API.
    'auto_index' => (bool) env('RAG_AUTO_INDEX', true),

    // Any API compatible with OpenAI embeddings. Changing the dimensions requires recreating rag_chunks.embedding.
    'embeddings' => [
        'api_key' => env('EMBEDDING_API_KEY') ?: env('GEMINI_API_KEY'),
        'url' => env('EMBEDDING_URL', 'https://generativelanguage.googleapis.com/v1beta/openai'),
        'model' => env('EMBEDDING_MODEL', 'gemini-embedding-001'),
        'dimensions' => (int) env('EMBEDDING_DIMENSIONS', 768),
        'batch' => (int) env('EMBEDDING_BATCH', 50),
    ],

    // Characters per chunk and how many of them the next chunk repeats, so an idea split in two keeps its context.
    'chunk' => [
        'size' => (int) env('RAG_CHUNK_SIZE', 1200),
        'overlap' => (int) env('RAG_CHUNK_OVERLAP', 200),
    ],

    'search' => [
        'limit' => (int) env('RAG_SEARCH_LIMIT', 8),
        'min_similarity' => (float) env('RAG_MIN_SIMILARITY', 0.3),
    ],

    'assistant' => [
        'history_turns' => (int) env('ASSISTANT_HISTORY_TURNS', 6),
        'max_steps' => 2,
    ],

    'pdf' => [
        'max_pages' => (int) env('RAG_PDF_MAX_PAGES', 100),
    ],

];
