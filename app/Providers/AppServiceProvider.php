<?php

namespace App\Providers;

use App\Http\Responses\PasskeyDeletedResponse;
use App\Http\Responses\PasskeyLoginResponse;
use App\Http\Responses\PasskeyRegistrationResponse;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\LineItem;
use App\Models\Payment;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Contracts\PasskeyDeletedResponse as PasskeyDeletedResponseContract;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse as PasskeyLoginResponseContract;
use Laravel\Passkeys\Contracts\PasskeyRegistrationResponse as PasskeyRegistrationResponseContract;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // We register our own webauthn routes in routes/api.php (matching this
        // app's api/auth:sanctum conventions), so the package's own web-middleware
        // routes are disabled. Must happen during register() so it takes effect
        // before PasskeysServiceProvider::boot() decides whether to load them.
        Passkeys::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            // This helps our local testing to avoid throttling restrictions
            $attempts = (config('app.env') === 'local') ? 1000 : 5;

            return
                Limit::perMinute($attempts)->by($request->input('email'))
                    ->response(function (Request $request, array $headers) {
                        return response()->json([
                            'status' => 'Request failed.',
                            'message' => 'Too many invalid attempts.  Please try again in a few minutes.',
                            'data' => [],
                        ], 200);
                    });
        });

        // v1 routes only ever find the signed-in user's own records, so a record that
        // belongs to someone else is a 404 and its existence isn't revealed.
        foreach (['customer' => Customer::class, 'invoice' => Invoice::class, 'payment' => Payment::class, 'line_item' => LineItem::class] as $name => $model) {
            Route::bind($name, fn (string $id) => $model::where('user_id', Auth::id())->findOrFail($id));
        }

        // Override the package's default responses so passkey ceremonies
        // return this app's HttpResponses envelope (and, for login, a Sanctum
        // token) instead of the package's redirect/Blade-oriented defaults.
        $this->app->singleton(PasskeyLoginResponseContract::class, PasskeyLoginResponse::class);
        $this->app->singleton(PasskeyRegistrationResponseContract::class, PasskeyRegistrationResponse::class);
        $this->app->singleton(PasskeyDeletedResponseContract::class, PasskeyDeletedResponse::class);
    }
}
