<?php

/*
| brotzka/laravel-dotenv-editor: the app uses the DotenvEditor class (installer, payment settings) but not the package's
| web page for editing .env (`admin/env*`). Its routes sat behind a middleware alias that does not exist and one of them
| deletes backups through a GET. Everything else keeps the package defaults (mergeConfigFrom).
*/
return [
    'activated' => false,
];
