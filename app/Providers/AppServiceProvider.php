<?php

namespace App\Providers;

use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The API exposes resources at the top level without a "data" wrapper.
        JsonResource::withoutWrapping();

        foreach (['reservation' => Reservation::class, 'room' => Room::class] as $parameter => $model) {
            Route::bind($parameter, static function (string $value) use ($model): Model {
                $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                abort_if($id === false, 404);

                // Bind an integer so MySQL compares identifiers without string coercion.
                return $model::findOrFail($id);
            });
        }
    }
}
