<?php

declare(strict_types=1);

namespace App\Modules\Workforce\Http\Controllers;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\Workforce\Http\Requests\WorkforceRequest;
use App\Modules\Workforce\Repositories\WorkforceRecords;
use App\Modules\Workforce\Services\Attendance;
use App\Modules\Workforce\Services\Holidays;
use App\Modules\Workforce\Services\Leave;
use App\Modules\Workforce\Services\Schedule;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class WorkforceController
{
    public function __construct(
        private readonly WorkforceRecords $records,
    ) {}

    public function schedule(WorkforceRequest $request, Schedule $schedule): JsonResponse
    {
        $days = $request->route('operation') === 'day' ? 1 : 14;

        return $this->data($schedule->calendar($this->actor($request), $request->validated('date'), $days));
    }

    public function requests(WorkforceRequest $request): JsonResponse
    {
        return $this->data(['bookings_available' => false, 'waiting_count' => null]);
    }

    public function today(WorkforceRequest $request, Attendance $attendance): JsonResponse
    {
        return $this->data($attendance->today($this->actor($request)));
    }

    public function month(WorkforceRequest $request, Attendance $attendance): JsonResponse
    {
        return $this->data($attendance->month($this->actor($request), $request->validated('month')));
    }

    public function clock(WorkforceRequest $request, Attendance $attendance): Response
    {
        $actor = $this->actor($request);
        $session = $request->validated('session');
        if ($request->route('operation') === 'in') {
            $attendance->checkIn($actor, $session);
        } else {
            $attendance->checkOut($actor, $session);
        }

        return response()->noContent();
    }

    public function leave(WorkforceRequest $request, Leave $leave): JsonResponse
    {
        return $this->data($leave->listing($this->actor($request)));
    }

    public function ask(WorkforceRequest $request, Leave $leave): Response
    {
        $leave->request($this->actor($request), $request->validated());

        return response()->noContent();
    }

    public function decide(WorkforceRequest $request, Leave $leave, string $record): Response
    {
        $leave->decide($this->actor($request), $record, $request->validated('status'), (int) $request->validated('expected_revision'));

        return response()->noContent();
    }

    public function holidays(WorkforceRequest $request): JsonResponse
    {
        return $this->data($this->records->holidays($this->actor($request))->orderBy('date')->paginate(25, ['id', 'date', 'name', 'revision'])->toArray());
    }

    public function changeHoliday(WorkforceRequest $request, Holidays $holidays): Response
    {
        $holidays->change($this->actor($request), $request->route('record'), $request->validated());

        return response()->noContent();
    }

    private function actor(WorkforceRequest $request): MemberContext
    {
        return $request->attributes->get(MemberContext::class);
    }

    private function data(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store');
    }
}
