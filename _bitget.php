<?php

return [
    'implemented' => false,
    'rest_ticker' => 'https://api.bitget.com/api/v2/mix/market/tickers?productType=USDT-FUTURES',
    'rest_book'   => 'https://api.bitget.com/api/v2/mix/market/depth',
    'ping'        => 'https://api.bitget.com/api/v2/public/time',
    'ws'          => 'wss://ws.bitget.com/v2/ws/public',
];
