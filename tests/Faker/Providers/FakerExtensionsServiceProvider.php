<?php

namespace Tests\Faker\Providers;

use Faker\Factory;
use Faker\Generator;
use Illuminate\Support\ServiceProvider;
use Tests\Faker\Generators\PaylianceGenerator;

/**
 * @class FakerExtensionsServiceProvider
 *
 * A custom Faker provider for generating fake Payliance-related data.
 */
class FakerExtensionsServiceProvider extends ServiceProvider
{
    /**
     * Register services a Payliance fake service provider.
     *
     * @return void
     */
    public function register()
    {
        if (! $this->app->environment(['testing'])) {
            return;
        }

        $this->app->singleton(Generator::class, function () {
            $faker = Factory::create();
            $faker->addProvider(new PaylianceGenerator($faker));

            return $faker;
        });

        $this->app->bind(
            abstract: Generator::class.':'.config('app.faker_locale'),
            concrete: Generator::class
        );
    }
}
