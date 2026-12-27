<?php

namespace Modules\DisposableSpecial\Http\Controllers;

use App\Contracts\Controller;
use App\Models\Enums\AircraftStatus;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\DisposableSpecial\Listeners\Expense_Maintenance;
use Modules\DisposableSpecial\Models\DS_Maintenance;

class DS_MaintenanceController extends Controller
{
    public function index()
    {
        $active_maint = $this->PrepareCollection('active');
        $maintenance = $this->PrepareCollection();

        return view('DSpecial::maintenance.index', [
            'DBasic'      => check_module('DisposableBasic'),
            'activemaint' => $active_maint,
            'maintenance' => $maintenance,
            'staff_check' => Auth::user()->ability('admin', 'admin-access'),
        ]);
    }

    public function index_admin()
    {
        $active_maint = $this->PrepareCollection('active');
        $maintenance = $this->PrepareCollection();

        return view('DSpecial::admin.maintenance', [
            'activemaint' => $active_maint,
            'maintenance' => $maintenance,
        ]);
    }

    public function PrepareCollection($type = null)
    {
        if ($type === 'active') {
            // Ongoing Maintenance
            return DS_Maintenance::with('aircraft')->whereNotNull(['act_note', 'act_start', 'act_end'])->get();
        } else {
            // Maintenance Required Aircraft
            return DS_Maintenance::with('aircraft')->whereNull(['act_note', 'act_start', 'act_end'])
                ->where(function ($query) {
                    $query->where('curr_state', '<', 80)
                    ->orWhere('rem_ta', '<', 600)
                    ->orWhere('rem_tb', '<', 600)
                    ->orWhere('rem_tc', '<', 600)
                    ->orWhere('rem_ca', '<', 3)
                    ->orWhere('rem_cb', '<', 3)
                    ->orWhere('rem_cc', '<', 3);
                })->orderby('curr_state', 'asc')->paginate(20);
        }
    }

    public function finish_maint(Request $request)
    {
        if (empty($request->id) || empty($request->act_note)) {
            flash()->error('Maintenance NOT performed !');

            return redirect(route('DSpecial.maint_admin'));
        }

        $now = Carbon::now();
        $maint = DS_Maintenance::where('id', $request->id)->first();
        $aircraft = $maint->aircraft;

        if (empty($aircraft)) {
            flash()->error('Aircraft NOT Found... Maintenance NOT Performed !');

            return redirect(route('DSpecial.maint_admin'));
        }

        if ($request->ops === 'manual') {
            $maint->last_state = $maint->curr_state.','.$maint->cycle_a.','.$maint->cycle_b.','.$maint->cycle_c.','.$maint->time_a.','.$maint->time_b.','.$maint->time_c;
            $maint_expense = app(Expense_Maintenance::class);
            $maint_expense->MaintenanceChecks($request->act_note, $aircraft, false, null, $maint);
            Log::debug('Disposable Maintenance, '.$request->act_note.' performed manually for '.$aircraft->registration);
            flash()->success('Maintenance Started');
        } else {
            $maint->act_note = null;
            $maint->act_start = null;
            $maint->act_end = null;
            $maint->last_note = $request->act_note;
            $maint->last_time = $now;
            $maint->save();

            if ($aircraft->status === AircraftStatus::MAINTENANCE) {
                $aircraft->status = AircraftStatus::ACTIVE;
                $aircraft->save();
            }
            flash()->success('Maintenance Performed');
        }

        return back();
    }
}
