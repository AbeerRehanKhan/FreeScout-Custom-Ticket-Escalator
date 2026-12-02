<?php

Route::group([
    'middleware' => ['web', 'auth'],
    'prefix'     => 'manage/ticket-escalator',
    'namespace'  => 'Modules\TicketEscalator\Http\Controllers'
], function () {
    Route::get('/', 'TicketEscalatorController@index')->name('ticketescalator.index');
    Route::post('/save', 'TicketEscalatorController@save')->name('ticketescalator.save');
});
