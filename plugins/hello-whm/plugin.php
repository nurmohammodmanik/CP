<?php
// Hello WHM — sample plugin. Renders a small widget on the root dashboard.
// A plugin widget function is named whm_plugin_widget_<slug> (dashes -> _).
function whm_plugin_widget_hello_whm(): string
{
    return '<div class="card"><b>Hello WHM plugin</b> — this widget comes from '
        . 'plugins/hello-whm/plugin.php. Disable or delete the plugin on the '
        . 'Manage Plugins page to remove it.</div>';
}
