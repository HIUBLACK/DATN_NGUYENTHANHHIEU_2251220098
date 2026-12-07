<?php

use App\Http\Controllers\MessageController;
use Illuminate\Support\Facades\Route;

return static function (string $prefix, string $role): void {
    Route::prefix($prefix)->name($role.'.messages.')->group(function () {
        Route::post('/tu-ho-so/{application}', [MessageController::class, 'start'])
            ->whereUuid('application')->middleware('throttle:message-start')->name('start');
        Route::get('/chua-doc', [MessageController::class, 'unread'])->middleware('throttle:message-read')->name('unread');
        Route::get('/{id}/lich-su', [MessageController::class, 'history'])
            ->whereNumber('id')->middleware('throttle:message-read')->name('history');
        Route::get('/{id}/moi', [MessageController::class, 'updates'])
            ->whereNumber('id')->middleware('throttle:message-read')->name('updates');
        Route::post('/{id}/gui', [MessageController::class, 'send'])
            ->whereNumber('id')->middleware('throttle:message-send')->name('send');
        Route::post('/{id}/da-doc', [MessageController::class, 'markRead'])
            ->whereNumber('id')->middleware('throttle:message-read')->name('mark-read');
    });
};
