<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    dd(phpinfo());
    return view('welcome');
});
