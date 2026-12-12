<?php

return [
    'implemented' => false,
    'rest_ticker' => 'https://api.bybit.com/v5/market/tickers?category=linear',
    'rest_book'   => 'https://api.bybit.com/v5/market/orderbook?category=linear&symbol=BTCUSDT',
    'ping'        => 'https://api.bybit.com/v5/market/time',
    'ws'          => 'wss://stream.bybit.com/v5/public/linear',
];
