<?php

namespace App\Providers;

use App\Analysis\Contracts\TranscriptAnalyzer;
use App\Analysis\HttpAnalyzer;
use App\Analysis\RelativeDateParser;
use App\Analysis\RuleBasedAnalyzer;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RelativeDateParser::class, fn () => new RelativeDateParser((int) config('extractor.last_workday')));

        $this->app->bind(TranscriptAnalyzer::class, function ($app) {
            return match (config('extractor.driver')) {
                'http' => new HttpAnalyzer(
                    baseUrl: (string) config('extractor.http.base_url'),
                    apiKey: (string) config('extractor.http.api_key'),
                    model: (string) config('extractor.http.model'),
                    timeout: (int) config('extractor.http.timeout'),
                ),
                default => new RuleBasedAnalyzer($app->make(RelativeDateParser::class)),
            };
        });
    }

    public function boot(): void
    {
        //
    }
}
