<?php

/*
 * Only the settings this app changes; Livewire merges the rest from its own config.
 */
return [

    /*
     * Livewire (and the Alpine it bundles) is loaded from resources/js/app.js through Vite,
     * so the app has one Alpine instance on every page. Livewire must not inject its own copy.
     */
    'inject_assets' => false,

];
