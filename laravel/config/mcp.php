<?php

// Solo le chiavi che cambiamo: il resto arriva dai default di laravel/mcp
// (mergeConfigFrom nel suo service provider).
return [

    // Origini browser ammesse su /mcp oltre ad APP_URL (separate da virgola).
    // Le leggono sia il ValidateOrigin di laravel/mcp (sulla rotta dal 1.3)
    // sia il nostro McpOriginGuard: una sola lista, nessun 403 incrociato.
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('MCP_ALLOWED_ORIGINS', ''))))),

];
