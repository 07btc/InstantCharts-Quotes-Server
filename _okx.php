<?php

return [
    'implemented' => false,
    'rest_ticker' => 'https://www.okx.com/api/v5/market/tickers?instType=SWAP',
    'rest_book'   => 'https://www.okx.com/api/v5/market/books?instId=BTC-USDT-SWAP',
    'ping'        => 'https://www.okx.com/api/v5/public/time',
    'ws'          => 'wss://ws.okx.com:8443/ws/v5/public',
];
