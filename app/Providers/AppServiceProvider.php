<?php

namespace App\Providers;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;
use App\Models\Maintenance;
use App\Models\User;
use App\Models\Setting;
use App\Models\SnipeSCIMConfig;
use App\Models\AssetAttributeOverride;
use App\Models\AssetExpectedComponentState;
use App\Models\AssetModel;
use App\Models\AttributeDefinition;
use App\Models\AttributeOption;
use App\Models\Category;
use App\Models\ComponentDefinition;
use App\Models\ComponentDefinitionSubcomponentTemplate;
use App\Models\ComponentExpectedSubcomponentState;
use App\Models\ComponentInstance;
use App\Models\ComponentInstanceAttribute;
use App\Models\ModelNumber;
use App\Models\ModelNumberAttribute;
use App\Models\ModelNumberComponentTemplate;
use App\Models\TestType;
use App\Models\WorkflowProfile;
use App\Models\WorkflowProfileItem;
use App\Observers\AccessoryObserver;
use App\Observers\AssetObserver;
use App\Observers\UserObserver;
use App\Observers\ComponentObserver;
use App\Observers\ConsumableObserver;
use App\Observers\LicenseObserver;
use App\Observers\SettingObserver;
use App\Observers\MaintenanceObserver;
use App\Observers\WorkflowReadinessInvalidationObserver;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use App\Validation\SecureValidator;

/**
 * This service provider handles setting the observers on models
 *
 * PHP version 5.5.9
 * @version    v3.0
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap application services.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since [v3.0]
     * @return void
     */
    public function boot(UrlGenerator $url)
    {
        $this->app['validator']->resolver(
            fn ($translator, $data, $rules, $messages, $attributes) => new SecureValidator(
                $translator,
                $data,
                $rules,
                $messages,
                $attributes
            )
        );

        /**
         * This is a workaround for proxies/reverse proxies that don't always pass the proper headers.
         *
         * Here, we check if the APP_URL starts with https://, which we should always honor,
         * regardless of how well the proxy or network is configured.
         *
         * We'll force the https scheme if the APP_URL starts with https://, or if APP_FORCE_TLS is set to true.
         *
         */
        if ($this->app->runningUnitTests()) {
            Log::info('AppServiceProvider boot: running unit tests', ['app_url' => config('app.url')]);
            URL::forceRootUrl(config('app.url'));
            URL::forceScheme(parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'http');
        } else {
            Log::info('AppServiceProvider boot: normal mode', ['app_url' => config('app.url')]);
            if ((strpos(env('APP_URL'), 'https://') === 0) || (env('APP_FORCE_TLS'))) {
                $url->forceScheme('https');
            }

            // TODO - isn't it somehow 'gauche' to check the environment directly; shouldn't we be using config() somehow?
            if (! env('APP_ALLOW_INSECURE_HOSTS')) {  // unless you set APP_ALLOW_INSECURE_HOSTS, you should PROHIBIT forging domain parts of URL via Host: headers
                $url_parts = parse_url(config('app.url'));
                if ($url_parts && array_key_exists('scheme', $url_parts) && array_key_exists('host', $url_parts)) { // check for the *required* parts of a bare-minimum URL
                    URL::forceRootUrl(config('app.url'));
                } else {
                    Log::error("Your APP_URL in your .env is misconfigured - it is: ".config('app.url').". Many things will work strangely unless you fix it.");
                }
            }
        }

        \Illuminate\Pagination\Paginator::useBootstrap();

        Schema::defaultStringLength(191);
        Asset::observe(AssetObserver::class);
        Maintenance::observe(MaintenanceObserver::class);
        User::observe(UserObserver::class);
        Accessory::observe(AccessoryObserver::class);
        Component::observe(ComponentObserver::class);
        Consumable::observe(ConsumableObserver::class);
        License::observe(LicenseObserver::class);
        Setting::observe(SettingObserver::class);
        foreach (
            [
                AssetAttributeOverride::class,
                AssetExpectedComponentState::class,
                AssetModel::class,
                AttributeDefinition::class,
                AttributeOption::class,
                Category::class,
                ComponentDefinition::class,
                ComponentDefinitionSubcomponentTemplate::class,
                ComponentExpectedSubcomponentState::class,
                ComponentInstance::class,
                ComponentInstanceAttribute::class,
                ModelNumber::class,
                ModelNumberAttribute::class,
                ModelNumberComponentTemplate::class,
                TestType::class,
                WorkflowProfile::class,
                WorkflowProfileItem::class,
            ] as $readinessContextModel
        ) {
            $readinessContextModel::observe(WorkflowReadinessInvalidationObserver::class);
        }
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Only load rollbar if there is a rollbar key and the app is in production
        if (($this->app->environment('production')) && (config('logging.channels.rollbar.access_token'))) {
            $this->app->register(\Rollbar\Laravel\RollbarServiceProvider::class);
        }

        $this->app->singleton('ArieTimmerman\Laravel\SCIMServer\SCIMConfig', SnipeSCIMConfig::class); // this overrides the default SCIM configuration with our own
    
    }
}
