<?php
return [
    'defaults' => ['guard'=>'web','passwords'=>'employees'],
    'guards' => [
        'web' => ['driver'=>'session','provider'=>'employees'],
        'api' => ['driver'=>'sanctum','provider'=>'employees'],
    ],
    'providers' => [
        'users'     => ['driver'=>'eloquent','model'=>App\Models\Employee::class],
        'employees' => ['driver'=>'eloquent','model'=>App\Models\Employee::class],
    ],
    'passwords' => [
        'employees' => ['provider'=>'employees','table'=>'password_reset_tokens','expire'=>60,'throttle'=>60],
    ],
    'password_timeout' => 10800,
];