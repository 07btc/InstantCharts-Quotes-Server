<?php

return [
    'implemented' => false,
    'rest_ticker' => 'https://www.deribit.com/api/v2/public/ticker?instrument_name=BTC-PERPETUAL',
    'rest_book'   => 'https://www.deribit.com/api/v2/public/get_order_book?instrument_name=BTC-PERPETUAL',
    'ping'        => 'https://www.deribit.com/api/v2/public/test',
    'ws'          => 'wss://www.deribit.com/ws/api/v2',
];
