<?php
if (!defined('ABSPATH')) exit;

/**
 * Floating contact chat button (ported from the Foxtool chat module).
 *
 * Renders a fixed-position "contact us" widget in the site footer: either a
 * single button that expands into a list of channels, or one of five
 * always-visible stacked layouts.
 */
class MBQ_Chat {

    const CONTACT_TYPES = [
        'phone'     => 'Phone',
        'sms'       => 'SMS',
        'messenger' => 'Messenger',
        'telegram'  => 'Telegram',
        'zalo'      => 'Zalo',
        'whatsapp'  => 'Whatsapp',
        'viber'     => 'Viber',
        'skype'     => 'Skype',
        'tiktok'    => 'Tiktok',
        'mail'      => 'Mail',
        'maps'      => 'Maps',
        'custom'    => 'Custom',
    ];

    const SKINS = [
        'default'   => 'Nút tròn mở danh sách (mặc định)',
        'total'     => 'Cột icon đầy đủ',
        'effective' => 'Cột icon sát mép',
        'leaves'    => 'Icon bo góc lá',
        'floating'  => 'Icon viền màu',
        'tap'       => 'Bảng icon dọc',
    ];

    /** Largest horizontal/vertical offset accepted by settings and rendering. */
    const MAX_OFFSET = 300;

    public static function init() {
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_action('wp_footer', [__CLASS__, 'render']);
    }

    public static function is_enabled() {
        return get_option('mbq_chat_enabled', 'no') === 'yes';
    }

    public static function get_buttons() {
        $raw = get_option('mbq_chat_buttons', '');
        $items = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($items)) {
            return [];
        }

        $clean = [];
        foreach ($items as $item) {
            if (!is_array($item)) continue;

            $type_raw = isset($item['type']) && is_string($item['type']) ? $item['type'] : '';
            $type = isset(self::CONTACT_TYPES[$type_raw]) ? $type_raw : 'custom';

            $value = isset($item['value']) && is_scalar($item['value']) ? trim((string) $item['value']) : '';
            if ($value === '') continue;

            $clean[] = [
                'type'  => $type,
                'text'  => isset($item['text']) && is_scalar($item['text']) ? sanitize_text_field((string) $item['text']) : '',
                'value' => $value,
                'icon'  => isset($item['icon']) && is_string($item['icon']) ? $item['icon'] : '',
            ];
        }
        return $clean;
    }

    public static function enqueue_assets() {
        if (!self::is_enabled() || is_admin()) {
            return;
        }
        wp_enqueue_style(
            'mbq-chat-css',
            MBQ_STORE_URL . 'assets/css/mbq-chat.css',
            [],
            mbq_store_asset_version('assets/css/mbq-chat.css')
        );
        wp_enqueue_script(
            'mbq-chat-js',
            MBQ_STORE_URL . 'assets/js/mbq-chat.js',
            [],
            mbq_store_asset_version('assets/js/mbq-chat.js'),
            true
        );
    }

    private static function icons() {
        static $icons = null;
        if ($icons !== null) {
            return $icons;
        }

        $icons = [
            'phone' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2"><g transform="matrix(0.117188,0,0,0.117188,4.99027,4.99027)"><path d="M278.669,172.38L278.674,172.38C312.199,172.38 339.785,199.966 339.785,233.491L339.785,233.5C339.833,237.752 343.345,241.225 347.597,241.225C351.85,241.225 355.362,237.752 355.41,233.5C355.391,191.41 320.759,156.781 278.669,156.767C278.64,156.767 278.61,156.766 278.581,156.766C274.298,156.766 270.775,160.29 270.775,164.573C270.775,168.855 274.298,172.379 278.581,172.379C278.61,172.379 278.64,172.378 278.669,172.378L278.669,172.38ZM266.876,222.358C266.847,222.358 266.817,222.359 266.788,222.359C262.505,222.359 258.982,218.835 258.982,214.553C258.982,210.27 262.505,206.747 266.788,206.747L266.898,206.747C288.884,206.747 306.976,224.839 306.976,246.825L306.976,246.837C306.928,251.089 303.416,254.562 299.164,254.562C294.911,254.562 291.399,251.089 291.351,246.837L291.351,246.828C291.351,233.404 280.305,222.358 266.881,222.358L266.876,222.358ZM317.7,415.5C293.023,411.142 268.671,399.821 247.415,386.838C222.827,371.802 199.86,353.06 179.488,332.682C159.116,312.304 140.366,289.352 125.33,264.741C112.358,243.488 101.007,219.129 96.673,194.465C95.632,188.948 95.946,183.259 97.588,177.89C99.333,172.575 102.325,167.755 106.314,163.833L138.862,131.294C142.014,128.163 147.179,128.163 150.331,131.294L208.8,189.751C211.925,192.909 211.925,198.07 208.8,201.228L177.726,232.311C173.173,236.832 172.57,244.062 176.311,249.275C188.332,265.886 201.703,281.477 216.289,295.889C230.692,310.481 246.283,323.851 262.9,335.861C268.104,339.611 275.337,339.011 279.852,334.454L310.952,303.374C312.465,301.853 314.527,301.001 316.672,301.01C318.825,301.006 320.893,301.857 322.421,303.374L380.883,361.834C384.008,364.991 384.008,370.151 380.883,373.308L348.334,405.85C340.428,414.045 328.876,417.684 317.7,415.5ZM278.669,111.691C274.388,111.691 270.865,108.168 270.865,103.887C270.865,99.607 274.388,96.084 278.669,96.084L278.676,96.084C354.056,96.084 416.084,158.112 416.084,233.492L416.084,233.5C416.084,237.786 412.557,241.313 408.271,241.313C403.985,241.313 400.458,237.786 400.458,233.5C400.463,166.683 345.486,111.697 278.669,111.691Z" style="fill:#fff"/></g></svg>',
            'sms' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2;"><g><g id="SMS"><path d="M49.827,17.703l-29.654,-0c-2.258,0.002 -4.116,1.86 -4.118,4.118l-0,18.122c0.002,2.258 1.86,4.116 4.118,4.118l1.648,0l-0,6.553c-0.007,0.686 0.409,1.309 1.045,1.566c0.615,0.249 1.323,0.094 1.779,-0.388l7.412,-7.731l17.77,0c2.258,-0.002 4.116,-1.86 4.118,-4.118l0,-18.122c-0.002,-2.258 -1.86,-4.116 -4.118,-4.118Zm-24.712,7.413l8.238,0c0.451,0 0.823,0.372 0.823,0.824c0,0.452 -0.372,0.823 -0.823,0.823l-8.238,0c-0.451,0 -0.823,-0.371 -0.823,-0.823c-0,-0.452 0.372,-0.824 0.823,-0.824Zm16.475,11.532l-16.475,0c-0.451,0 -0.823,-0.372 -0.823,-0.824c-0,-0.452 0.372,-0.823 0.823,-0.823l16.475,-0c0.452,-0 0.823,0.371 0.823,0.823c0,0.452 -0.371,0.824 -0.823,0.824Zm3.295,-4.942l-19.77,-0c-0.451,-0 -0.823,-0.372 -0.823,-0.824c-0,-0.452 0.372,-0.824 0.823,-0.824l19.77,0c0.451,0 0.823,0.372 0.823,0.824c0,0.452 -0.372,0.824 -0.823,0.824Z" style="fill:#fff;fill-rule:nonzero;"/></g></g></svg>',
            'messenger' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2"><g transform="matrix(0.129883,0,0,0.129912,1.75004,1.74647)"><g id="Layer_2"><g id="Color"><g id="_38.Messenger"><path id="Icon" d="M256,121.263C181.592,121.263 121.263,177.179 121.263,246.164C121.557,284.737 140.214,320.949 171.453,343.579L171.992,387.604C172.025,389.299 173.428,390.676 175.124,390.676C175.667,390.676 176.201,390.534 176.674,390.265L218.745,366.383C230.901,369.598 243.426,371.206 256,371.166C330.408,371.166 390.737,315.251 390.737,246.265C390.737,177.28 330.408,121.263 256,121.263ZM266.105,286.316L237.305,256.337C235.613,254.59 232.947,254.176 230.804,255.326L180.278,282.543C180.017,282.667 179.731,282.731 179.442,282.731C178.37,282.731 177.488,281.849 177.488,280.777C177.488,280.314 177.653,279.865 177.954,279.512L237.811,216.421C238.625,215.549 239.767,215.054 240.96,215.054C242.153,215.054 243.295,215.549 244.109,216.421L272.842,246.973C274.526,248.758 277.221,249.188 279.377,248.017L329.061,221.069C329.364,220.883 329.712,220.784 330.068,220.784C331.121,220.784 331.988,221.651 331.988,222.704C331.988,223.233 331.77,223.738 331.385,224.101L272.505,286.484C271.688,287.399 270.517,287.923 269.29,287.923C268.079,287.923 266.922,287.413 266.105,286.518L266.105,286.316Z" style="fill:#fff;fill-rule:nonzero"/></g></g></g></g></svg>',
            'telegram' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2"><g id="Artboard" transform="matrix(0.139052,0,0,0.139052,-0.155916,-0.888138)"><path id="Path-3" d="M115.88,253.298C190.509,220.783 240.274,199.347 265.173,188.991C336.267,159.421 351.04,154.284 360.668,154.114C362.786,154.077 367.521,154.602 370.588,157.091C375.138,160.783 375.164,168.797 374.659,174.101C370.806,214.581 354.136,312.814 345.655,358.152C342.066,377.336 335,383.769 328.16,384.398C313.294,385.766 302.005,374.573 287.606,365.135C265.075,350.365 252.346,341.171 230.475,326.759C205.2,310.103 221.585,300.949 235.989,285.988C239.759,282.073 305.26,222.494 306.528,217.089C306.687,216.413 306.834,213.893 305.337,212.563C303.84,211.233 301.631,211.687 300.037,212.049C297.777,212.562 261.783,236.353 192.055,283.421C181.838,290.437 172.584,293.855 164.293,293.676C155.152,293.479 137.57,288.508 124.499,284.259C108.467,279.048 95.725,276.292 96.835,267.442C97.413,262.831 103.761,258.117 115.88,253.298Z" style="fill:#fff"/></g></svg>',
            'zalo' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 50 50" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2;"><path d="M25.004,10.45l-0.015,-0c-7.978,-0 -14.544,6.565 -14.544,14.543c0,2.609 0.702,5.17 2.032,7.415l-1.951,5.367c-0.053,0.145 -0.08,0.298 -0.08,0.453c0,0.725 0.597,1.322 1.322,1.322c0.154,0 0.307,-0.027 0.452,-0.079l5.368,-1.952c2.245,1.33 4.807,2.031 7.416,2.031c7.982,0 14.551,-6.568 14.551,-14.55c-0,-7.982 -6.569,-14.55 -14.551,-14.55Zm0.939,18.021l-0,0.021c-0,0.293 0.254,0.548 0.56,0.548l0.752,-0l0,-6.143l-1.312,-0l-0,0.435c-0.528,-0.386 -1.181,-0.613 -1.888,-0.613c-1.759,-0 -3.186,1.427 -3.186,3.186c-0,1.759 1.427,3.186 3.186,3.186c0.706,0 1.359,-0.23 1.888,-0.62Zm7.976,-5.803c-1.772,-0 -3.212,1.44 -3.212,3.211c0,1.772 1.44,3.212 3.212,3.212c1.771,-0 3.211,-1.44 3.211,-3.212c0,-1.771 -1.44,-3.211 -3.211,-3.211Zm-5.073,6.372l0.931,-0l-0,-8.131l-1.402,-0l-0,7.659c-0,0.255 0.204,0.472 0.471,0.472Zm-8.321,-8.131l-6.538,-0l-0,1.402l4.537,-0l-4.474,5.544c-0.14,0.204 -0.242,0.395 -0.242,0.828l0,0.357l6.169,-0c0.306,-0 0.56,-0.255 0.56,-0.561l0,-0.752l-4.766,0l4.206,-5.276c0.063,-0.077 0.178,-0.217 0.229,-0.28l0.026,-0.039c0.242,-0.357 0.293,-0.662 0.293,-1.032l-0,-0.191Zm3.53,6.869c-1.033,0 -1.874,-0.841 -1.874,-1.873c0,-1.032 0.841,-1.873 1.874,-1.873c1.032,-0 1.873,0.841 1.873,1.873c0,1.032 -0.828,1.873 -1.873,1.873Zm9.864,0c-1.045,0 -1.886,-0.841 -1.886,-1.886c-0,-1.045 0.841,-1.886 1.886,-1.886c1.045,-0 1.886,0.841 1.886,1.886c0,1.045 -0.841,1.886 -1.886,1.886Z" style="fill:#fff;"/></svg>',
            'whatsapp' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2"><g transform="matrix(0.117188,0,0,0.117188,5,5)"><g id="Layer_2"><g id="_09.whatsapp"><g id="icon"><path d="M368.873,143.127C339.069,113.026 298.424,96.072 256.064,96.072C168.977,96.072 97.315,167.734 97.315,254.821C97.315,279.829 103.225,304.487 114.56,326.778L97.716,408.553C97.363,410.197 97.711,411.917 98.676,413.295C100.106,415.409 102.711,416.421 105.193,415.825L185.338,396.829C207.289,407.739 231.471,413.418 255.983,413.418C343.054,413.418 414.703,341.769 414.703,254.698C414.703,212.941 398.225,172.827 368.873,143.127ZM343.884,342.575C306.191,380.161 248.354,389.561 200.698,365.847L189.527,360.32L140.393,371.956L140.538,371.345L150.72,321.891L145.251,311.098C120.893,263.259 130.159,204.798 168.116,166.836C216.333,118.635 295.667,118.635 343.884,166.836C344.082,167.064 344.296,167.278 344.524,167.476C392.13,215.79 391.842,294.611 343.884,342.575Z" style="fill:#fff;fill-rule:nonzero"/><path d="M339.52,306.298C333.498,315.782 323.985,327.389 312.029,330.269C291.084,335.331 258.938,330.444 218.938,293.149L218.444,292.713C183.273,260.102 174.138,232.96 176.349,211.433C177.571,199.215 187.753,188.16 196.335,180.945C198.404,179.18 201.036,178.209 203.756,178.209C208.285,178.209 212.405,180.9 214.225,185.047L227.171,214.138C228.883,217.977 228.333,222.463 225.745,225.775L219.2,234.269C216.333,237.85 215.928,242.841 218.182,246.836C221.847,253.265 230.633,262.72 240.378,271.476C251.316,281.367 263.447,290.415 271.127,293.498C275.323,295.212 280.165,294.195 283.316,290.938L290.909,283.287C293.888,280.35 298.23,279.237 302.255,280.378L333.004,289.105C337.877,290.601 341.227,295.132 341.227,300.23C341.227,302.371 340.636,304.471 339.52,306.298Z" style="fill:#fff;fill-rule:nonzero"/></g></g></g></g></svg>',
            'viber' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2;"><g><g id="_x31_2.Viber"><path id="Icon_36_" d="M39.46,12.692l-8.92,-0c-8.585,-0 -15.609,7.024 -15.609,15.609l-0,6.69c-0,6.02 3.512,11.539 8.92,14.104l-0,7.47c-0,0.669 0.836,1.003 1.282,0.502l6.466,-6.467l7.861,-0c8.585,-0 15.609,-7.024 15.609,-15.609l0,-6.69c0,-8.585 -7.024,-15.609 -15.609,-15.609Zm5.853,29.267l-2.285,2.23c-2.398,2.341 -8.585,-0.334 -14.049,-5.909c-5.463,-5.575 -7.86,-11.819 -5.574,-14.16l2.229,-2.23c0.837,-0.836 2.23,-0.78 3.178,0.056l3.233,3.345c1.171,1.17 0.669,3.177 -0.836,3.623c-1.059,0.335 -1.784,1.505 -1.449,2.565c0.557,2.453 3.679,5.574 6.02,6.188c1.06,0.223 2.23,-0.335 2.621,-1.394c0.501,-1.505 2.508,-1.951 3.623,-0.781l3.234,3.345c0.891,0.781 0.891,2.174 0.055,3.122Zm-8.306,-18.675c-0.223,-0 -0.446,-0 -0.669,0.056c-0.39,0.055 -0.781,-0.279 -0.836,-0.669c-0.056,-0.391 0.278,-0.781 0.669,-0.837c0.278,-0.055 0.557,-0.055 0.836,-0.055c4.069,-0 7.414,3.344 7.414,7.414c0,0.279 0,0.557 -0.055,0.836c-0.056,0.39 -0.446,0.725 -0.837,0.669c-0.39,-0.056 -0.724,-0.446 -0.669,-0.836c0,-0.223 0.056,-0.446 0.056,-0.669c0.056,-3.233 -2.62,-5.909 -5.909,-5.909Zm4.46,5.965c-0,0.39 -0.335,0.724 -0.725,0.724c-0.39,0 -0.725,-0.334 -0.725,-0.724c0,-1.617 -1.338,-2.955 -2.954,-2.955c-0.391,0 -0.725,-0.334 -0.725,-0.725c-0,-0.39 0.334,-0.724 0.725,-0.724c2.397,-0.056 4.404,1.951 4.404,4.404Zm5.686,2.397c-0.112,0.39 -0.502,0.669 -0.948,0.557c-0.39,-0.111 -0.613,-0.501 -0.501,-0.892c0.167,-0.669 0.222,-1.338 0.222,-2.062c0,-4.906 -4.013,-8.92 -8.919,-8.92l-0.669,0c-0.39,0 -0.781,-0.279 -0.781,-0.669c0,-0.39 0.279,-0.78 0.669,-0.78c0.279,-0 0.558,-0.056 0.781,-0.056c5.742,-0 10.425,4.683 10.425,10.425c-0,0.78 -0.112,1.616 -0.279,2.397Z" style="fill:#fff;fill-rule:nonzero;"/></g></g></svg>',
            'skype' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2;"><g><g id="_x31_3.Skype"><path id="Icon_40_" d="M54.383,39.346c2.99,-13.399 -8.761,-25.562 -22.572,-23.243c-7.473,-4.638 -17.419,0.619 -17.419,9.534c-0,2.062 0.567,4.02 1.546,5.669c-2.732,13.451 9.07,25.459 22.882,22.934c9.74,5.153 20.459,-5.102 15.563,-14.894Zm-13.09,8.091c-3.607,1.494 -9.585,1.494 -13.193,-0.412c-5.153,-2.732 -6.029,-8.916 -1.597,-8.916c3.349,-0 2.267,3.917 5.669,5.463c1.546,0.721 4.895,0.773 6.802,-0.516c1.907,-1.288 1.752,-3.298 0.722,-4.226c-2.732,-2.525 -10.617,-1.546 -14.224,-5.978c-1.546,-1.907 -1.855,-5.308 0.051,-7.782c3.35,-4.329 13.194,-4.586 17.42,-1.34c3.916,3.041 2.834,7.009 -0.31,7.009c-3.762,0 -1.803,-4.947 -7.936,-4.947c-4.432,-0 -6.184,3.144 -3.041,4.69c4.226,2.164 14.997,1.443 14.997,9.688c0,3.402 -2.113,5.927 -5.36,7.267Z" style="fill:#fff;fill-rule:nonzero;"/></g></g></svg>',
            'tiktok' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2;"><g><path d="M53.575,24.193c-2.42,-0 -4.652,-0.82 -6.445,-2.203c-2.056,-1.585 -3.533,-3.911 -4.055,-6.592c-0.129,-0.662 -0.198,-1.345 -0.205,-2.046l-6.911,0l-0,19.317l-0.009,10.58c0,2.829 -1.801,5.228 -4.297,6.071c-0.724,0.245 -1.507,0.361 -2.322,0.315c-1.04,-0.058 -2.014,-0.379 -2.861,-0.897c-1.803,-1.103 -3.025,-3.104 -3.058,-5.392c-0.052,-3.577 2.775,-6.493 6.269,-6.493c0.689,0 1.352,0.116 1.972,0.325l0,-7.178c-0.654,-0.099 -1.32,-0.151 -1.993,-0.151c-3.825,0 -7.402,1.627 -9.958,4.556c-1.933,2.214 -3.092,5.038 -3.271,8c-0.234,3.891 1.157,7.589 3.857,10.318c0.396,0.401 0.813,0.773 1.248,1.116c2.315,1.821 5.144,2.809 8.124,2.809c0.673,-0 1.339,-0.051 1.993,-0.15c2.784,-0.422 5.352,-1.725 7.379,-3.775c2.491,-2.518 3.867,-5.861 3.882,-9.418l-0.036,-15.801c1.189,0.938 2.488,1.714 3.882,2.316c2.169,0.936 4.468,1.41 6.834,1.409l0,-7.038c0.002,0.002 -0.018,0.002 -0.019,0.002Z" style="fill:#fff;fill-rule:nonzero;"/></g></svg>',
            'mail' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2"><g transform="matrix(0.117188,0,0,0.117188,5,5)"><path d="M277.216,97.344C224.864,90.72 174.4,108.736 138.688,147.168C103.04,185.6 88.736,237.568 99.456,289.792C111.904,350.272 158.688,398.144 218.656,411.776C231.2,414.656 243.744,416.064 256.128,416.064C280.736,416.064 304.736,410.464 326.944,399.456C334.848,395.52 338.08,385.92 334.176,377.984C330.208,370.048 320.672,366.88 312.704,370.752C285.984,384.032 255.904,387.424 225.76,380.576C178.72,369.888 140.576,330.784 130.816,283.36C122.176,241.376 133.632,199.68 162.144,168.928C190.688,138.208 231.104,123.712 273.12,129.088C336.352,137.28 384,194.688 384,262.688L384,272C384,289.664 369.664,304 352,304C334.336,304 320,289.664 320,272L320,208C320,199.168 312.832,192 304,192C297.44,192 291.84,195.968 289.376,201.6C279.84,195.584 268.64,192 256,192C218.304,192 192,221.6 192,264C192,306.4 218.304,336 256,336C275.872,336 292.416,327.616 303.776,313.6C315.52,327.2 332.672,336 352,336C387.296,336 416,307.296 416,272L416,262.688C416,178.656 356.352,107.584 277.216,97.344ZM256,304C236.256,304 224,288.672 224,264C224,239.328 236.256,224 256,224C275.744,224 288,239.328 288,264C288,288.672 275.744,304 256,304Z" style="fill:#fff;fill-rule:nonzero"/></g></svg>',
            'maps' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2"><g transform="matrix(0.0952291,0,0,0.0952291,10.1997,10.3547)"><path d="M360,11.2C299.2,11.2 250,60 248,122.8C246.4,180.8 302,257.2 335.2,297.2C341.2,304.4 350.4,308.8 360,308.8C369.6,308.8 378.4,304.4 384.8,297.2C418,256.8 474,180.8 472,122.8C470,60 420.8,11.2 360,11.2ZM360,163.2C338,163.2 320,145.2 320,123.2C320,101.2 338,83.2 360,83.2C382,83.2 400,101.2 400,123.2C400,145.2 382,163.2 360,163.2Z" style="fill:#fff;fill-rule:nonzero"/><path d="M49.6,392.8C51.2,397.6 56,400.8 60.8,400.8C62,400.8 63.6,400.4 64.8,400L166.4,363.2L215.6,498.4C217.2,503.2 222,506.4 226.8,506.4C228,506.4 229.6,506 230.8,505.6C237.2,503.2 240.4,496.4 238,490.4L184.8,343.2L142.4,226.8C140,220.4 133.2,217.2 127.2,219.6C120.8,222 117.6,228.8 120,234.8L158.4,340L56.8,376.8C50.4,379.6 47.2,386.4 49.6,392.8Z" style="fill:#fff;fill-rule:nonzero"/><path d="M224.8,230.8L198.4,240.4L187.6,210.4C185.2,204 178.4,200.8 172.4,203.2C166,205.6 162.8,212.4 165.2,218.4L180,260C181.6,264.8 186.4,268 191.2,268C192.4,268 194,267.6 195.2,267.2L232.8,253.6C239.2,251.2 242.4,244.4 240,238.4C237.6,232.4 230.8,228.8 224.8,230.8Z" style="fill:#fff;fill-rule:nonzero"/><path d="M196.4,304.8L260.8,481.2C262.4,486 267.2,489.2 272,489.2C273.2,489.2 274.8,488.8 276,488.4C282.4,486 285.6,479.2 283.2,473.2L257.2,401.6L384.8,355.2L394.4,381.6C396,386.4 400.8,389.6 405.6,389.6C406.8,389.6 408.4,389.2 409.6,388.8C416,386.4 419.2,379.6 416.8,373.6L407.2,347.2L433.6,337.6C440,335.2 443.2,328.4 440.8,322.4C438.4,316 431.6,312.8 425.6,315.2L388,328.8L249.2,379.6L223.2,308L268,291.2C274.4,288.8 277.2,282 275.2,275.6C272.8,269.2 266,266.4 259.6,268.4L203.2,289.2C202.312,289.552 198.8,291.056 196.828,294.996C194.488,299.652 196.124,304.084 196.4,304.8Z" style="fill:#fff;fill-rule:nonzero"/></g></svg>',
            'main_default' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2"><g transform="matrix(0.136295,0,0,0.136295,0.0974349,0.0969444)"><path d="M278.669,172.38L278.674,172.38C312.199,172.38 339.785,199.966 339.785,233.491L339.785,233.5C339.833,237.752 343.345,241.225 347.597,241.225C351.85,241.225 355.362,237.752 355.41,233.5C355.391,191.41 320.759,156.781 278.669,156.767C278.64,156.767 278.61,156.766 278.581,156.766C274.298,156.766 270.775,160.29 270.775,164.573C270.775,168.855 274.298,172.379 278.581,172.379C278.61,172.379 278.64,172.378 278.669,172.378L278.669,172.38ZM266.876,222.358C266.847,222.358 266.817,222.359 266.788,222.359C262.505,222.359 258.982,218.835 258.982,214.553C258.982,210.27 262.505,206.747 266.788,206.747L266.898,206.747C288.884,206.747 306.976,224.839 306.976,246.825L306.976,246.837C306.928,251.089 303.416,254.562 299.164,254.562C294.911,254.562 291.399,251.089 291.351,246.837L291.351,246.828C291.351,233.404 280.305,222.358 266.881,222.358L266.876,222.358ZM317.7,415.5C293.023,411.142 268.671,399.821 247.415,386.838C222.827,371.802 199.86,353.06 179.488,332.682C159.116,312.304 140.366,289.352 125.33,264.741C112.358,243.488 101.007,219.129 96.673,194.465C95.632,188.948 95.946,183.259 97.588,177.89C99.333,172.575 102.325,167.755 106.314,163.833L138.862,131.294C142.014,128.163 147.179,128.163 150.331,131.294L208.8,189.751C211.925,192.909 211.925,198.07 208.8,201.228L177.726,232.311C173.173,236.832 172.57,244.062 176.311,249.275C188.332,265.886 201.703,281.477 216.289,295.889C230.692,310.481 246.283,323.851 262.9,335.861C268.104,339.611 275.337,339.011 279.852,334.454L310.952,303.374C312.465,301.853 314.527,301.001 316.672,301.01C318.825,301.006 320.893,301.857 322.421,303.374L380.883,361.834C384.008,364.991 384.008,370.151 380.883,373.308L348.334,405.85C340.428,414.045 328.876,417.684 317.7,415.5ZM278.669,111.691C274.388,111.691 270.865,108.168 270.865,103.887C270.865,99.607 274.388,96.084 278.669,96.084L278.676,96.084C354.056,96.084 416.084,158.112 416.084,233.492L416.084,233.5C416.084,237.786 412.557,241.313 408.271,241.313C403.985,241.313 400.458,237.786 400.458,233.5C400.463,166.683 345.486,111.697 278.669,111.691Z" style="fill:#fff"/></g></svg>',
            'main_2' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2"><g transform="matrix(0.0851563,0,0,0.0851563,13.2,13.2)"><g><path d="M256,0C114.848,0 0,114.848 0,256L0,496C0,504.832 7.168,512 16,512L256,512C397.152,512 512,397.152 512,256C512,114.848 397.152,0 256,0ZM272,320L144,320C135.168,320 128,312.832 128,304C128,295.168 135.168,288 144,288L272,288C280.832,288 288,295.168 288,304C288,312.832 280.832,320 272,320ZM368,224L144,224C135.168,224 128,216.832 128,208C128,199.168 135.168,192 144,192L368,192C376.832,192 384,199.168 384,208C384,216.832 376.832,224 368,224Z" style="fill:#fff;fill-rule:nonzero"/></g></g></svg>',
            'main_3' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2"><g transform="matrix(0.0851563,0,0,0.0903548,13.2,11.8692)"><path d="M307.66,465.229C307.66,447.533 293.314,433.187 275.618,433.187L236.382,433.187C227.884,433.187 219.734,436.563 213.725,442.572C207.716,448.581 204.34,456.731 204.34,465.229C204.34,482.925 218.686,497.271 236.382,497.271L275.618,497.271C293.314,497.271 307.66,482.925 307.66,465.229ZM67.361,382.606C72.713,383.015 79.188,383.25 85.692,382.869C89.157,400.441 97.765,416.739 110.614,429.589C127.672,446.646 150.807,456.229 174.93,456.229L187.156,456.229C186.617,459.179 186.34,462.19 186.34,465.229C186.34,468.302 186.617,471.311 187.148,474.229L174.93,474.229C146.033,474.229 118.319,462.75 97.886,442.317C81.585,426.015 70.982,405.08 67.361,382.606ZM58.205,363.453C43.994,361.057 30.77,354.301 20.447,343.977C7.355,330.885 0,313.128 0,294.613L0,252.07C0,233.555 7.355,215.798 20.447,202.706C33.539,189.614 51.296,182.258 69.811,182.258L74.458,182.258C81.886,88.502 160.328,14.729 256,14.729C351.672,14.729 430.114,88.502 437.542,182.258L442.189,182.258C460.704,182.258 478.461,189.614 491.553,202.706C504.645,215.798 512,233.555 512,252.07L512,294.613C512,313.128 504.645,330.885 491.553,343.977C478.461,357.07 460.704,364.425 442.189,364.425L421.588,364.425C413.044,364.425 406.118,357.498 406.118,348.955L406.118,196.847C406.118,113.939 338.908,46.729 256,46.729C173.092,46.729 105.882,113.939 105.882,196.847L105.882,348.955C105.882,354.987 102.429,360.214 97.391,362.765C83.523,367.577 62.016,364.096 58.205,363.453Z" style="fill:#fff"/></g></svg>',
            'main_4' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2"><g transform="matrix(0.0851561,0,0,0.0882948,13.2,12.3965)"><g><path d="M492.381,104.546C472.735,77.513 438.33,53.113 395.505,35.843C352.91,18.667 303.454,9.168 256.245,9.101C209.032,8.983 159.515,18.384 116.859,35.426C73.959,52.567 39.473,76.861 19.755,103.83C0.817,129.732 -4.641,157.651 3.97,184.569C9.557,202.03 25.852,213.78 44.528,213.807L108.479,213.867L108.543,213.867C121.295,213.866 133.276,208.284 141.418,198.545C149.474,188.91 152.81,176.318 150.574,163.996C150.508,163.634 150.429,163.275 150.338,162.918L146.973,149.836C165.607,140.945 207.827,123.767 256.048,124.04C304.234,124.287 346.425,141.455 365.081,150.35L361.662,163.358C361.565,163.727 361.482,164.097 361.414,164.47C359.143,176.785 362.444,189.386 370.471,199.044C378.6,208.824 390.589,214.442 403.374,214.461L467.325,214.521L467.389,214.521C486.03,214.52 502.33,202.825 507.958,185.4C516.651,158.489 511.265,130.531 492.381,104.546Z" style="fill:#fff;fill-rule:nonzero"/></g><g><path d="M400.596,279.807L352.906,229.732C350.022,226.704 346.024,224.991 341.843,224.991L311.023,224.991L311.023,204.168C311.023,195.731 304.183,188.89 295.745,188.89C287.307,188.89 280.467,195.73 280.467,204.168L280.467,224.991L231.545,224.991L231.545,204.168C231.545,195.731 224.705,188.89 216.267,188.89C207.829,188.89 200.989,195.73 200.989,204.168L200.989,224.991L170.17,224.991C165.989,224.991 161.99,226.705 159.107,229.732L111.417,279.807C74.025,319.069 53.432,370.551 53.432,424.769L53.432,487.622C53.432,496.06 60.272,502.9 68.71,502.9L443.302,502.9C451.74,502.9 458.58,496.06 458.58,487.622L458.58,424.769C458.581,370.551 437.988,319.07 400.596,279.807ZM256.006,447.054C211.916,447.054 176.047,411.184 176.047,367.094C176.047,323.005 211.917,287.135 256.006,287.135C300.095,287.135 335.965,323.005 335.965,367.094C335.965,411.184 300.095,447.054 256.006,447.054Z" style="fill:#fff;fill-rule:nonzero"/></g><g><path d="M256.006,317.691C228.764,317.691 206.603,339.853 206.603,367.094C206.603,394.336 228.765,416.498 256.006,416.498C283.247,416.498 305.409,394.336 305.409,367.094C305.409,339.854 283.247,317.691 256.006,317.691Z" style="fill:#fff;fill-rule:nonzero"/></g></g></svg>',
            'main_5' => '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2"><g transform="matrix(0.0996465,0,0,0.0996743,9.49049,9.45768)"><g id="Layer_2"><path d="M59.947,59.947C29.653,90.027 29.653,187.947 59.947,217.387C82.68,233.994 110.585,242.01 138.667,240C166.749,242.01 194.653,233.994 217.387,217.387C247.68,187.307 247.68,89.387 217.387,59.947C187.093,30.507 90.027,29.653 59.947,59.947Z" style="fill:#fff;fill-rule:nonzero"/><path d="M59.947,294.613C29.653,324.693 29.653,422.613 59.947,452.053C82.68,468.661 110.585,476.677 138.667,474.667C166.749,476.677 194.653,468.661 217.387,452.053C247.68,421.973 247.68,324.053 217.387,294.613C187.093,265.173 90.027,264.32 59.947,294.613Z" style="fill:#fff;fill-rule:nonzero"/><path d="M373.333,240C401.415,242.01 429.32,233.994 452.053,217.387C482.347,187.307 482.347,89.387 452.053,59.947C421.76,30.507 324.053,29.653 294.613,59.947C265.173,90.24 264.32,187.947 294.613,217.387C317.347,233.994 345.251,242.01 373.333,240Z" style="fill:#fff;fill-rule:nonzero"/><path d="M294.613,294.613C264.32,324.693 264.32,422.613 294.613,452.053C317.347,468.661 345.251,476.677 373.333,474.667C401.415,476.677 429.32,468.661 452.053,452.053C482.347,421.973 482.347,324.053 452.053,294.613C421.76,265.173 324.693,264.32 294.613,294.613Z" style="fill:#fff;fill-rule:nonzero"/></g></g></svg>',
        ];
        return $icons;
    }

    /**
     * Resolve the href for a channel, or '' when the value is unusable.
     */
    private static function href_for($type, $value) {
        switch ($type) {
            case 'phone':
                return 'tel:' . preg_replace('/[^0-9+]/', '', $value);
            case 'sms':
                return 'sms:' . preg_replace('/[^0-9+]/', '', $value);
            case 'messenger':
                return 'https://m.me/' . rawurlencode(ltrim($value, '@'));
            case 'telegram':
                return 'https://telegram.me/' . rawurlencode(ltrim($value, '@'));
            case 'zalo':
                return 'https://zalo.me/' . rawurlencode($value);
            case 'whatsapp':
                return 'https://wa.me/' . rawurlencode(preg_replace('/[^0-9]/', '', $value));
            case 'viber':
                return 'viber://chat?number=' . rawurlencode($value);
            case 'skype':
                return 'skype:' . rawurlencode($value) . '?chat';
            case 'tiktok':
                return 'https://www.tiktok.com/@' . rawurlencode(ltrim($value, '@'));
            case 'mail':
                return 'mailto:' . sanitize_email($value);
            default:
                return $value;
        }
    }

    public static function sanitize_svg($svg) {
        $svg = (string) $svg;
        if ($svg === '') {
            return '';
        }

        // The icon is pasted by an administrator, so it is semi-trusted input.
        // Parse it and keep only passive SVG elements/attributes: a deny-list
        // of tags can be bypassed with syntax like <svg/onload=...>.
        if (!class_exists('DOMDocument')) {
            return ''; // Fail closed; the caller falls back to the default icon.
        }

        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // A pasted fragment often omits the namespace, which makes loadXML fail.
        $to_parse = preg_match('/xmlns\s*=/i', $svg) ? $svg : str_replace('<svg', '<svg xmlns="http://www.w3.org/2000/svg"', $svg);
        $loaded = $doc->loadXML($to_parse, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded || !$doc->documentElement || strtolower($doc->documentElement->nodeName) !== 'svg') {
            return '';
        }

        self::scrub_node($doc->documentElement);

        $out = $doc->saveXML($doc->documentElement);
        return is_string($out) ? $out : '';
    }

    const SVG_ELEMENTS = [
        'svg', 'g', 'path', 'circle', 'rect', 'polygon', 'polyline', 'ellipse', 'line',
        'defs', 'clippath', 'lineargradient', 'radialgradient', 'stop', 'text', 'tspan',
        'title', 'desc', 'symbol',
    ];

    const SVG_ATTRIBUTES = [
        'class', 'width', 'height', 'viewbox', 'version', 'xmlns', 'xmlns:xlink',
        'preserveaspectratio', 'style', 'fill', 'fill-rule', 'clip-rule', 'clip-path',
        'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit',
        'opacity', 'fill-opacity', 'stroke-opacity', 'transform', 'd', 'id',
        'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'points',
        'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform',
        'xlink:href', 'href', 'font-size', 'font-family', 'font-weight', 'text-anchor',
    ];

    /**
     * Recursively drop disallowed elements and attributes in place.
     */
    private static function scrub_node(DOMNode $node) {
        if ($node->hasChildNodes()) {
            $children = [];
            foreach ($node->childNodes as $child) {
                $children[] = $child;
            }
            foreach ($children as $child) {
                if ($child->nodeType === XML_ELEMENT_NODE) {
                    if (!in_array(strtolower($child->nodeName), self::SVG_ELEMENTS, true)) {
                        $node->removeChild($child);
                        continue;
                    }
                    self::scrub_node($child);
                } elseif ($child->nodeType !== XML_TEXT_NODE) {
                    // Comments, CDATA and processing instructions carry no value here.
                    $node->removeChild($child);
                }
            }
        }

        if (!$node->attributes) {
            return;
        }

        $remove = [];
        foreach ($node->attributes as $attr) {
            $name = strtolower($attr->nodeName);
            if (!in_array($name, self::SVG_ATTRIBUTES, true)) {
                $remove[] = $attr->nodeName;
                continue;
            }

            $value = (string) $attr->nodeValue;

            // Any url(...) reference (fill, clip-path, filter, style…) must be a
            // local fragment; an external or data: URL can pull in a remote
            // resource even though the markup itself is passive.
            if (preg_match_all('/url\s*\(\s*([\'"]?)([^)\'"]*)\1\s*\)/i', $value, $urls)) {
                foreach ($urls[2] as $ref) {
                    if (!preg_match('/^#[\w-]+$/', trim($ref))) {
                        $remove[] = $attr->nodeName;
                        break;
                    }
                }
            }

            // References must stay local; external/script URLs are dropped.
            if ($name === 'href' || $name === 'xlink:href') {
                if (!preg_match('/^#[\w-]+$/', trim($value))) {
                    $remove[] = $attr->nodeName;
                }
            }

            // CSS escapes (\6a avascript:) defeat a literal keyword check, so
            // drop any declaration carrying a backslash or a script keyword.
            if ($name === 'style' && preg_match('/\\\\|expression|javascript:|@import/i', $value)) {
                $remove[] = $attr->nodeName;
            }
        }
        foreach (array_unique($remove) as $name) {
            $node->removeAttribute($name);
        }
    }

    private static function icon_for($button) {
        $icons = self::icons();
        if ($button['type'] === 'custom') {
            $custom = self::sanitize_svg($button['icon']);
            return $custom !== '' ? $custom : $icons['main_default'];
        }
        return isset($icons[$button['type']]) ? $icons[$button['type']] : $icons['main_default'];
    }

    /**
     * Escape an href for output. esc_url() would strip the viber:/skype:
     * schemes, so non-web channels fall back to esc_attr after the scheme has
     * already been fixed by href_for().
     */
    private static function safe_href($type, $href) {
        if ($type === 'maps' || $type === 'custom') {
            $scheme = strtolower((string) wp_parse_url($href, PHP_URL_SCHEME));
            if (!in_array($scheme, ['http', 'https'], true)) {
                return '';
            }
            return esc_url($href);
        }
        if (in_array($type, ['phone', 'sms', 'mail'], true)) {
            return esc_url($href, ['tel', 'sms', 'mailto']);
        }
        if (in_array($type, ['viber', 'skype'], true)) {
            return esc_attr($href);
        }
        return esc_url($href);
    }

    private static function render_links($newtab) {
        $buttons = self::get_buttons();
        if (empty($buttons)) {
            return;
        }

        foreach ($buttons as $button) {
            $href = self::safe_href($button['type'], self::href_for($button['type'], $button['value']));
            if ($href === '') continue;

            // tel:/sms:/mailto:/viber:/skype: must stay in the current context,
            // otherwise the OS handler opens inside a blank browser tab.
            $is_app_scheme = in_array($button['type'], ['phone', 'sms', 'mail', 'viber', 'skype'], true);
            $use_target = $newtab && !$is_app_scheme;

            $label = $button['text'] !== '' ? $button['text'] : self::CONTACT_TYPES[$button['type']];
            $rel = ($use_target || $button['type'] === 'maps' || $button['type'] === 'custom') ? ' rel="nofollow noopener"' : ' rel="nofollow"';

            printf(
                '<a class="mbq-cco mbq-cco%s%s"%s%s title="%s" href="%s"><i>%s</i><span>%s</span></a>',
                esc_attr($button['type']),
                $button['type'] === 'custom' ? ' mbq-cco-cus' : '',
                $use_target ? ' target="_blank"' : '',
                $rel,
                esc_attr($label),
                $href,
                self::icon_for($button),
                esc_html($label)
            );
        }
    }

    private static function inline_css() {
        $skin = get_option('mbq_chat_skin', 'default');
        $side = get_option('mbq_chat_position', 'left') === 'right' ? 'right' : 'left';
        $offset_x = max(0, min(self::MAX_OFFSET, absint(get_option('mbq_chat_offset_x', '10'))));
        $offset_y = max(0, min(self::MAX_OFFSET, absint(get_option('mbq_chat_offset_y', '10'))));
        $opacity = (float) get_option('mbq_chat_opacity', '1');
        $opacity = max(0.1, min(1.0, $opacity));
        $radius = max(0, min(50, absint(get_option('mbq_chat_radius', '50'))));
        $color = sanitize_hex_color(get_option('mbq_chat_color', '#4caf50')) ?: '#4caf50';
        $icon_color = sanitize_hex_color(get_option('mbq_chat_icon_color', '')) ?: '';

        $selector = $skin === 'default' ? '.mbq-chatbox' : '.mbq-chatbox-skin' . self::skin_index($skin);
        $rules = [];
        $rules[] = sprintf('%s{%s:%dpx;bottom:%dpx;%s:auto;}', $selector, $side, $offset_x, $offset_y, $side === 'left' ? 'right' : 'left');
        $rules[] = sprintf('%s a:hover span{%s:%dpx;%s:auto;}', $selector, $side === 'left' ? 'left' : 'right', $side === 'left' ? 35 : 55, $side === 'left' ? 'right' : 'left');

        if ($skin === 'default') {
            $rules[] = sprintf('.mbq-chatbox #mbq-chat-button{background:%s;box-shadow:0 0 0 0 %s;opacity:%s;border-radius:%dpx;}', $color, $color, $opacity, $radius);
            $rules[] = sprintf('.mbq-chatbox #mbq-chat-button, .mbq-chaton svg{border-radius:%dpx;}', $radius);
        } elseif ($skin === 'tap') {
            $rules[] = sprintf('%s{opacity:%s;border-radius:%dpx;}', $selector, $opacity, $radius);
        } else {
            $rules[] = sprintf('%s svg{opacity:%s;}', $selector, $opacity);
            if ($skin === 'leaves') {
                $rules[] = sprintf('%s i, %s svg, %s a:hover span{border-radius:0 %dpx 0 %dpx;}', $selector, $selector, $selector, $radius, $radius);
            } elseif ($skin === 'floating') {
                $rules[] = sprintf('%s svg path{fill:%s !important;} %s svg{border:2px solid %s !important;}', $selector, $icon_color ?: '#4caf50', $selector, $icon_color ?: '#4caf50');
            } else {
                $rules[] = sprintf('%s i, %s svg, %s a:hover span{border-radius:%dpx;}', $selector, $selector, $selector, $radius);
            }
        }

        if ($icon_color !== '') {
            $rules[] = sprintf('.mbq-cco svg{background:%s !important;}', $icon_color);
        }

        // Slide the widget off its own side of the screen when hiding. The
        // distance must cover the widget's width plus its offset from the edge,
        // otherwise a large offset leaves it visible after the translate.
        $sign = $side === 'right' ? '' : '-';
        $rules[] = sprintf(
            '%s.mbq-chat-hide{transform:translateX(calc(%s100%% %s %dpx));}',
            $selector,
            $sign,
            $side === 'right' ? '+' : '-',
            $offset_x + 20
        );

        return implode('', $rules);
    }

    private static function skin_index($skin) {
        $map = ['total' => 1, 'effective' => 2, 'leaves' => 3, 'floating' => 4, 'tap' => 5];
        return isset($map[$skin]) ? $map[$skin] : 0;
    }

    public static function render() {
        if (!self::is_enabled() || is_admin() || empty(self::get_buttons())) {
            return;
        }

        $skin = get_option('mbq_chat_skin', 'default');
        if (!isset(self::SKINS[$skin])) {
            $skin = 'default';
        }
        $newtab = get_option('mbq_chat_newtab', 'yes') === 'yes';
        $hide_on_scroll = get_option('mbq_chat_hide_on_scroll', 'no') === 'yes';
        $style_attr = $hide_on_scroll ? ' id="mbq-chat-mojs"' : '';

        if ($skin !== 'default') {
            printf('<div class="mbq-chatbox-skin%d"%s>', self::skin_index($skin), $style_attr);
            self::render_links($newtab);
            echo '</div>';
            printf('<style>%s</style>', wp_strip_all_tags(self::inline_css()));
            return;
        }

        $main_icon_key = get_option('mbq_chat_main_icon', 'main_default');
        $icons = self::icons();
        $main_icon = isset($icons[$main_icon_key]) ? $icons[$main_icon_key] : $icons['main_default'];
        ?>
        <div class="mbq-chatbox"<?php echo $style_attr; ?>>
            <div class="mbq-chaton-full" id="mbq-chat-overlay" style="display:none"></div>
            <div class="mbq-chaton" id="mbq-chat-panel" style="display:none">
                <div class="mbq-chaton-scroll">
                    <?php self::render_links($newtab); ?>
                </div>
            </div>
            <button type="button" title="<?php esc_attr_e('Liên hệ', 'mbq-store'); ?>" id="mbq-chat-button"><?php echo $main_icon; ?></button>
        </div>
        <?php
        printf('<style>%s</style>', wp_strip_all_tags(self::inline_css()));
    }
}
