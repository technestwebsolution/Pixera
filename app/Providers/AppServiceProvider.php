<?php

namespace App\Providers;

use App\Modules\CRM\Contracts\ClientCatalog;
use App\Modules\CRM\Contracts\ClientReads;
use App\Modules\CRM\Contracts\LeadReads;
use App\Modules\CRM\Repositories\ClientRepository;
use App\Modules\CRM\Repositories\LeadRepository;
use App\Modules\CRM\Services\ClientDirectory;
use App\Modules\Finance\Contracts\AcceptedQuotation;
use App\Modules\Finance\Contracts\QuotationReads;
use App\Modules\Finance\Repositories\QuotationRepository;
use App\Modules\Finance\Services\AcceptedQuoteSnapshot;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(LeadReads::class, LeadRepository::class);
        $this->app->bind(AcceptedQuotation::class, AcceptedQuoteSnapshot::class);
        $this->app->bind(QuotationReads::class, QuotationRepository::class);
        $this->app->bind(ClientReads::class, ClientRepository::class);
        $this->app->bind(ClientCatalog::class, ClientDirectory::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
