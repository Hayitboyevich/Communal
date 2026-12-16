
<?php

return [
    'company' => [
        'url' => 'https://back.meninguyim.mjko.uz/api/company-list-basic',
        'login' => 'R2025Estr',
        'password' => 'InfoMC&^_0@2025nY',
    ],

    'home' => [
        'url' => 'https://back.meninguyim.mjko.uz/api/api-home-list?companyid=',
        'login' => '076f02b1748d7043b622205c434c60898b1a26cce4bfd4fb80b63126eff7b394',
        'password' => '*&!&#alia'.now()->format('Y-m-d H'),
    ],
    // Kadastr (get-cad-info, faqat POST): ClaimController::cadastr, CadastrService
    'cadastr' => [
        'url' => env('CADASTR_URL', 'https://api.shaffofqurilish.uz/api/v1/get-cad-info'),
        'login' => env('CADASTR_LOGIN', 'dev@gasn'),
        'password' => env('CADASTR_PASSWORD', 'EkN`9?@{3v0j'),
        'timeout' => (int) env('CADASTR_TIMEOUT', 15),
    ],
    'hybrid' => [
        'url' => 'https://gm.post.uz',
        'grant_type' => 'client_credentials',
        'client_id' => 'Wdxz8JHzR4U58UQINIUOVCSTI0SKMSIWDEdaw8Q',
        'client_secret' => 'nAvHP3GQsvgVDFbmegALsmJEw',
//        'url' => 'https://hybrid.pochta.uz',
//        'grant_type' => 'password',
//        'username' => '998998599402',
//        'password' => '11223344',
    ]
];
