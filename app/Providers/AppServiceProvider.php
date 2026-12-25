<?php

namespace App\Providers;

use App\Models\Parish;
use App\Repositories\ArchiveRecordRepository;
use App\Repositories\MetricBookRepository;
use App\Repositories\ParishRepository;
use App\Repositories\RevisionMaterialRepository;
use App\Repositories\SettlementRepository;
use App\Repositories\SurnameRepository;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as MatchedRoute;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        $this->configureDefaults();
        $this->bindArchiveRoutes();
    }

    private function bindArchiveRoutes(): void
    {
        $repositories = [
            'book' => MetricBookRepository::class,
            'material' => RevisionMaterialRepository::class,
            'parish' => ParishRepository::class,
            'record' => ArchiveRecordRepository::class,
            'settlement' => SettlementRepository::class,
            'surname' => SurnameRepository::class,
        ];

        foreach ($repositories as $parameter => $repository) {
            Route::bind($parameter, function (string $value, MatchedRoute $route) use ($parameter, $repository): Model|int {
                $id = filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                abort_if($id === false || ! ctype_digit($value), 404);

                if ($route->named(
                    'archive.books.show',
                    'archive.households.show',
                    'archive.materials.index',
                    'archive.materials.show',
                    'archive.parish-surnames.export',
                    'archive.parish-surnames.index',
                    'archive.parish-surnames.show',
                    'archive.parishes.books',
                    'archive.parishes.show',
                    'archive.records.show',
                    'archive.settlements.index',
                    'archive.settlements.show',
                    'archive.surnames.show',
                )) {
                    return $id;
                }

                $parish = $route->parameter('parish');
                if ($parameter === 'surname' && $parish instanceof Parish && $route->enforcesScopedBindings()) {
                    return app(SurnameRepository::class)->findInParish($parish, $id);
                }

                return app($repository)->find($id);
            });
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
