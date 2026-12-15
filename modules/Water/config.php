<?php


return [
    'card' => [
        'clientId' => 'ogoh-fuqaro',
        'clientSecret' => 'jPI1DdC1OhTYxFw20y6HDa88zowdJgJM',
        'register' => 'https://api.viasandbox.uz/card/api/v1/card/register',
        'verify' => 'https://api.viasandbox.uz/card/api/v1/card/register/verify',
        'info' => 'https://api.viasandbox.uz/partner/card/info',
    ],

    'ogoh' => [
        'url' => 'https://ogohfuqaro.mc.uz/uz/mobile/status',
        'login' => 'suv_nazorat',
        'password' => 'Suv_nazorat@123####$$#',
    ],

    /**
     * Ogoh fuqaro integratsiyasi (murojaat qabul qilish va holatni qaytarish).
     */
    'ogoh_integration' => [
        // Murojaat yuborishga ruxsat etilgan foydalanuvchilar (users.login, Basic auth; users.type = 1 bo'lishi kerak)
        'receive_logins' => array_filter(explode(',', env('OGOH_RECEIVE_LOGINS', 'suv_nazorat'))),
        // Soha ogoh_sphere_maps da topilmasa ishlatiladigan tur (bo'sh - murojaat qabul qilinmaydi)
        'default_protocol_type_id' => env('OGOH_DEFAULT_PROTOCOL_TYPE_ID'),
        'default_monitoring_type_id' => env('OGOH_DEFAULT_MONITORING_TYPE_ID'),
        // Monitoring uchun asos: monitoring_bases.id (1 - "Murojaat asosida")
        'monitoring_base_id' => env('OGOH_MONITORING_BASE_ID', 1),
        // ogoh fuqaro natija fayllarini callback ichida yuklab oladi - shuning uchun zaxira bilan
        'timeout' => 30,
        'verify_ssl' => env('OGOH_VERIFY_SSL', true),
        'max_attempts' => 10,

        // Kalit = ogoh fuqarodagi tizim kodi (so'rovdagi "integration" maydoni).
        // target: protocol - Suv nazorati (Water), monitoring - Uy-joy nazorati (Apartment).
        // callback_* - ogoh fuqaro bergan Basic auth login/parol (callback API uchun).
        'systems' => [
            // Suv bo'limlari: ichimlik suvi, past bosim, suv sifati, magistral avariya
            'suv' => [
                'target' => 'protocol',
                'callback_username' => env('OGOH_SUV_CALLBACK_USERNAME', 'suv'),
                'callback_password' => env('OGOH_SUV_CALLBACK_PASSWORD'),
            ],
            // Uy-joy kommunal: kanalizatsiya, lyuk, hisoblagich, boshqa muammolar
            'ujk' => [
                'target' => 'monitoring',
                'callback_username' => env('OGOH_UJK_CALLBACK_USERNAME', 'ujk'),
                'callback_password' => env('OGOH_UJK_CALLBACK_PASSWORD'),
            ],
        ],
    ],

    'fine' => [
        'url' => 'https://api-data.shaffofqurilish.uz/api',
        'login' => 'COlaXTRoaCtu',
        'password' => 'rthS[o@[1Mc3fJ15J79T',
    ],

    'uzwater' => [
        'url' => 'https://api.shaffofqurilish.uz/api/v1/request/uzwater-subinfo-by-acc',
        'login' => 'dev@gasn',
        'password' => 'EkN`9?@{3v0j',
    ],
];
