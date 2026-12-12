<?php

namespace App\Providers;

use App\Modules\Bookings\Contracts\CommercialEvents;
use App\Modules\Bookings\Contracts\EventLinks;
use App\Modules\Bookings\Services\AccessibleEventLinks;
use App\Modules\Bookings\Services\CommercialEventDirectory;
use App\Modules\Bookings\Services\WorkforceSchedule;
use App\Modules\CRM\Contracts\ClientCatalog;
use App\Modules\CRM\Contracts\ClientReads;
use App\Modules\CRM\Contracts\LeadReads;
use App\Modules\CRM\Repositories\ClientRepository;
use App\Modules\CRM\Repositories\LeadRepository;
use App\Modules\CRM\Services\ClientDirectory;
use App\Modules\Finance\Contracts\AcceptedQuotation;
use App\Modules\Finance\Contracts\PaymentAccounts;
use App\Modules\Finance\Contracts\QuotationReads;
use App\Modules\Finance\Repositories\QuotationRepository;
use App\Modules\Finance\Services\AcceptedQuoteSnapshot;
use App\Modules\Finance\Services\PaymentObligations;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\Workforce\Contracts\BookingCommitments;
use App\Modules\Workforce\Contracts\BookingSchedule;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->bind(CommercialEvents::class, CommercialEventDirectory::class);
        $this->app->bind(EventLinks::class, AccessibleEventLinks::class);
        $this->app->bind(PaymentAccounts::class, PaymentObligations::class);
        $this->app->bind(BookingCommitments::class, WorkforceSchedule::class);
        $this->app->bind(BookingSchedule::class, WorkforceSchedule::class);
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
        if ($this->app->runningInConsole() && PHP_OS_FAMILY === 'Windows' && class_exists(ServeCommand::class)) {
            ServeCommand::$passthroughVariables = array_values(array_unique([
                ...ServeCommand::$passthroughVariables,
                'TMP',
                'TEMP',
                'TMPDIR',
                'USERPROFILE',
                'SYSTEMROOT',
            ]));
        }
    }
}
