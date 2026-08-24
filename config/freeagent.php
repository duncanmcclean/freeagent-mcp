<?php

return [

    'client_id' => env('FREEAGENT_CLIENT_ID'),

    'client_secret' => env('FREEAGENT_CLIENT_SECRET'),

    'sandbox' => env('FREEAGENT_SANDBOX', false),

    'redirect_uri' => env('FREEAGENT_REDIRECT_URI', 'http://localhost'),

    'user_agent' => env('FREEAGENT_USER_AGENT', 'freeagent-mcp (duncan)'),

];
