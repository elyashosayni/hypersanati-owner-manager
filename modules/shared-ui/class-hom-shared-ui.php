<?php

defined('ABSPATH') || exit;

final class HOM_Shared_UI {

    public static function render_assets(): void {

        $css = 'assets/css/shared-ui.css';
        $js  = 'assets/js/shared-ui.js';

        $css_url = add_query_arg(
            'ver',
            filemtime(HOM_PATH . $css),
            HOM_URL . $css
        );

        $js_url = add_query_arg(
            'ver',
            filemtime(HOM_PATH . $js),
            HOM_URL . $js
        );

        ?>
        <link rel="stylesheet"
              href="<?php echo esc_url($css_url); ?>">

        <script defer
                src="<?php echo esc_url($js_url); ?>"></script>
        <?php
    }
}
