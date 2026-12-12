<?php

return [
    'implemented' => true,
    'rest_ticker' => 'https://fapi.binance.com/fapi/v1/ticker/24hr',
    'rest_book'   => 'https://fapi.binance.com/fapi/v1/ticker/bookTicker',
    'ping'        => 'https://fapi.binance.com/fapi/v1/ping',
    'ws'          => 'wss://fstream.binance.com/stream?streams=!ticker@arr/!bookTicker',
];
