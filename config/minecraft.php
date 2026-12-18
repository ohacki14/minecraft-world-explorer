<?php

return [

    'version' => '0.5.0',

    'saves_path' => env('MINECRAFT_SAVES_PATH'),

    'map' => [

        'region_size' => 512,

        'cache' => [

            'version' => 1,

        ],

        'renderers' => [

            'heightmap' => [
                'version' => 1,
            ],

            'surface' => [
                'version' => 1,
            ],

            'map_data' => [
                'version' => 1,
            ],

            'relief' => [
                'version' => 1,
                'intensity' => 0.65,
            ],

        ],

        'biomes' => [
            'version' => 1,
        ],

        'palette' => [
            'version' => 1,
        ],

    ],

];
