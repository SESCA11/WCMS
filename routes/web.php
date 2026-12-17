<?php
use App\Http\Controllers\ThreeplComplaintReportController;
use App\Models\{ActivityLog,Assignment,Category,City,Closure,Complaint,ComplaintReport,CustomerSatisfactionSurvey,Evidence,FollowUp,Message,Revision,SlaConfiguration,User,Vendor};use App\Notifications\ComplaintNotification;use App\Services\ComplaintWorkflowService;use Illuminate\Support\Facades\{Auth,DB,Hash,Route,Schema,Storage};use Inertia\Inertia;
use Laravel\Prompts\Themes\Default\Concerns\InteractsWithStrings;
use NunoMaduro\Collision\Adapters\Phpunit\State;
use PhpOffice\PhpSpreadsheet\{Spreadsheet,Writer\Xlsx};
if (! function_exists('wcmsTicketNumber')) {
    function wcmsTicketNumber(?string $source = null): string { return app(\App\Services\TicketNumberGenerator::class)->next($source); }
}
if (! function_exists('wcmsSidebarTaskCounts')) {
    function      wcmsSidebarTaskCounts(User $user): array
    {
        $base = Complaint::query();

        if ($user->role === 'cs') {
            // The Monitoring Keluhan badge represents the actionable tickets
            // shown in the CS monitoring queue. Keep this query identical to
            // the queue rules below so closed/completed legacy tickets cannot
            // leave a stale badge behind.
            $monitoringQueue = Complaint::query()
                ->where('source', '<>', '3PL')
                ->whereNotIn('status', ['Rejected', 'Closed'])
                ->where(fn ($active) => $active
                    ->where('status', '<>', 'Siap Ditutup')
                    ->orWhereDoesntHave('followUps', fn ($followUp) => $followUp->where('status', 'Completed')))
                ->where(fn ($visible) => $visible
                    ->where('source', 'VM')
                    ->orWhere('created_by', $user->id)
                    ->orWhereHas('activities', fn ($activity) => $activity
                        ->where('action', 'complaint_linked')
                        ->where('user_id', $user->id)));

            $base->where(function ($query) use ($user) {
                $query->where('created_by', $user->id)
                    ->orWhere(fn ($vmTickets) => $vmTickets->where('source', 'VM')->where('status', 'Menunggu Follow-up Customer'));
            });
            return [
                'list' => (clone $base)->where('created_by', $user->id)->whereIn('status', ['New', 'Baru', 'Menunggu Verifikasi', 'Perlu Revisi Data'])->count(),
                'monitoring' => $monitoringQueue->count(),
                'followup' => FollowUp::query()->whereNotNull('issue_type')->whereNull('parent_follow_up_id')->where('assigned_cs_id', $user->id)->whereDoesntHave('children', fn ($child) => $child->where('status', 'Completed'))->whereHas('complaint', fn ($q) => $q->where('source', '<>', '3PL')->orWhereHas('threeplDetails', fn ($detail) => $detail->whereIn('issue_type', ComplaintReport::CS_ISSUES)))->count() + (clone $base)->where('status', 'Menunggu Follow-up Customer')->count(),
                // The sidebar renders this key for "Tindak Lanjut
                // Pelanggan". Include the legacy VM follow-up state as well;
                // otherwise the ticket is visible in monitoring but the CS
                // action badge stays at zero.
                'customer_followup' => FollowUp::query()->whereNotNull('issue_type')->whereNull('parent_follow_up_id')->where('assigned_cs_id', $user->id)->whereDoesntHave('children', fn ($child) => $child->where('status', 'Completed'))->whereHas('complaint', fn ($q) => $q->where('source', '<>', '3PL')->orWhereHas('threeplDetails', fn ($detail) => $detail->whereIn('issue_type', ComplaintReport::CS_ISSUES)))->count() + (clone $base)->where('status', 'Menunggu Follow-up Customer')->count(),
                'legacy_followup' => (clone $base)->where('status', 'Menunggu Follow-up Customer')->count(),
            ];
        }

        if ($user->role === 'vm') {
            $directVmIntake = fn ($query) => $query
                ->where('source', 'VM')
                ->where('category', Complaint::UNCLASSIFIED_CATEGORY)
                ->whereNull('verified_by')
                ->whereIn('status', ['New', 'Baru', 'Menunggu Verifikasi']);

            return [
                'list' => Complaint::where(function ($query) use ($directVmIntake) {
                    $query->where(function ($queue) use ($directVmIntake) {
                        $queue->where('source', 'CS')->where(fn($pending)=>$pending->whereIn('status', ['New', 'Baru', 'Menunggu Verifikasi'])->whereNull('verified_by')->orWhere('status','Reopen'))
                            ->whereNot(fn ($direct) => $directVmIntake($direct));
                    })
                        ->orWhere(fn ($threepl) => $threepl->where('source', '3PL')->where('status', 'New'));
                })->count(),
                'verification' => Complaint::where('source', 'CS')->whereIn('status', ['New', 'Baru', 'Menunggu Verifikasi'])->whereNull('verified_by')
                    ->whereNot(fn ($direct) => $directVmIntake($direct))->count(),
                'monitoring' => Complaint::where(function ($query) {
                    $query->where(fn ($vm) => $vm->where('source', 'VM')->whereIn('status', ['New','Baru','Menunggu Verifikasi','Perlu Revisi Data','Siap Assignment','Reopen','Dalam Penanganan', 'Diajukan untuk Review VM', 'Perlu Revisi', 'Revisi Penanganan', 'Menunggu Follow-up Customer', 'Menunggu Informasi CS', 'Siap Ditutup']))
                        ->orWhere(fn ($assigned) => $assigned->where('source', 'CS')->whereIn('status', ['Reopen','Dalam Penanganan', 'Diajukan untuk Review VM', 'Perlu Revisi', 'Revisi Penanganan', 'Menunggu Follow-up Customer', 'Menunggu Informasi CS', 'Siap Ditutup'])->whereHas('assignments'))
                        ->orWhere(fn ($threepl) => $threepl->where('source', '3PL')->where('status', 'New'));
                })->count(),
            ];
        }

        if ($user->role === '3pl' && $user->vendor_id !== null) {
            $base->where('vendor_id', $user->vendor_id)
                ->where(fn ($access) => $access
                    ->whereHas('assignments', fn ($assignment) => $assignment->where('vendor_id', $user->vendor_id))
                    ->orWhere(fn ($owned) => $owned->where('source', '3PL')->where('created_by', $user->id)));

            $newQueue = fn ($query) => $query->where('status', 'Dalam Penanganan')
                ->whereNull('accepted_at')
                ->where(fn ($status) => $status->whereNull('threepl_status')
                    ->orWhereIn('threepl_status', ['Baru', 'Baru Ditugaskan', 'Tugas Diterima', 'Menunggu Penanganan']));
            // An assignment remains in "Complaint Saya" until the vendor accepts it.
            // A draft/progress update must not move an unaccepted assignment into
            // monitoring, otherwise the same ticket is counted in both queues.
            $activeQueue = fn ($query) => $query->where(function ($active) {
                $active->where('source', '3PL')->where('status', 'New')
                    ->orWhere(function ($assigned) {
                        $assigned->whereNotNull('accepted_at')
                            ->whereIn('status', [
                                'Dalam Penanganan', 'Diajukan untuk Review VM', 'Perlu Revisi',
                                'Revisi Penanganan', 'Menunggu Follow-up Customer',
                                'Menunggu Informasi CS', 'Siap Ditutup',
                            ])
                            ->where(function ($status) {
                                $status->whereIn('threepl_status', ['Sedang Ditangani', 'On Process', 'Perlu Revisi', 'Perlu Perbaikan'])
                                    ->orWhereHas('handlings', fn ($handling) => $handling->whereIn('status', ['Draft', 'Progress', 'Submitted']));
                            });
                    });
            });

            return [
                'complaints' => (clone $base)->where($newQueue)->count(),
                'monitoring' => (clone $base)->where($activeQueue)->count(),
                'history' => (clone $base)->where('status', 'Closed')->count(),
                'followup' => FollowUp::query()->whereNotNull('issue_type')->whereNull('parent_follow_up_id')->whereDoesntHave('children', fn ($child) => $child->where('status', 'Completed'))->whereHas('complaint', fn ($q) => $q->where('source', '<>', '3PL')->orWhereHas('threeplDetails', fn ($detail) => $detail->whereIn('issue_type', ComplaintReport::CS_ISSUES)))->whereHas('complaint', fn ($q) => $q->where('vendor_id', $user->vendor_id)->where(fn ($owned) => $owned->whereHas('assignments', fn ($a) => $a->where('vendor_id', $user->vendor_id))->orWhere(fn ($input) => $input->where('source', '3PL')->where('created_by', $user->id))))->count(),
            ];
        }

        return [];
    }
}
if (! function_exists('wcmsCanManageComplaint')) {
    function wcmsCanManageComplaint(Complaint $complaint, User $user): bool
    {
        return match ($user->role) {
            'vm' => true,
            'cs' => (int) $complaint->created_by === (int) $user->id,
            '3pl' => $user->vendor_id !== null && (
                // A direct 3PL report belongs to its submitting account. Keep
                // the vendor check tolerant of legacy rows where only the
                // reporting vendor was persisted.
                ($complaint->source === '3PL'
                    && ((int) $complaint->created_by === (int) $user->id || $complaint->activities()->where('action', 'vm_push_3pl')->exists())
                    && ((int) $complaint->vendor_id === (int) $user->vendor_id || (int) $complaint->reporting_vendor_id === (int) $user->vendor_id))
                // For assigned tickets, the assignment is the authoritative
                // vendor relation and must remain usable even if an older
                // complaint row has a missing/stale vendor_id.
                || $complaint->assignments()->where('vendor_id', $user->vendor_id)->exists()
            ),
            default => false,
        };
    }
}
if (! function_exists('wcmsCanCsAccessComplaint')) {
    function wcmsCanCsAccessComplaint(Complaint $complaint, User $user): bool
    {
        if ($user->role !== 'cs') return false;
        return (int) $complaint->created_by === (int) $user->id
            || (int) $complaint->pic_user_id === (int) $user->id
            || $complaint->activities()->where('action', 'complaint_linked')->where('user_id', $user->id)->exists()
            // A VM ticket is one shared complaint record. CS may monitor and
            // open it immediately; workflow actions still remain protected by
            // their own status/role checks below.
            || $complaint->source === 'VM'
            || $complaint->followUps()->whereNull('parent_follow_up_id')->where('assigned_cs_id', $user->id)->whereNotNull('cs_assigned_at')->whereHas('complaint', fn ($q) => $q->where('source', '<>', '3PL')->orWhereHas('threeplDetails', fn ($detail) => $detail->whereIn('issue_type', ComplaintReport::CS_ISSUES)))->exists();
    }
}
if (! function_exists('wcmsRecordEvidenceUpload')) {
    function wcmsRecordEvidenceUpload(Evidence $evidence): void
    {
        $complaint = $evidence->complaint()->with('creator')->first();
        if (! $complaint) return;
        ActivityLog::create([
            'complaint_id' => $complaint->id,
            'user_id' => auth()->id(),
            'action' => 'evidence_uploaded',
            'details' => 'Bukti "'.$evidence->title.'" diunggah.',
        ]);
        $message = $complaint->ticket_no.' menerima bukti baru: '.$evidence->title.'.';
        User::query()->where('role', 'vm')->where('active', true)->get()->each(
            fn (User $user) => $user->notify(new ComplaintNotification('Bukti complaint diunggah', $message, $complaint->id))
        );
        if ($complaint->creator && $complaint->creator->role === 'cs' && $complaint->creator->active) {
            $complaint->creator->notify(new ComplaintNotification('Bukti complaint diperbarui', $message, $complaint->id));
        }
    }
}
if (! function_exists('wcmsMarkComplaintMessagesRead')) {
    function wcmsMarkComplaintMessagesRead(Complaint $complaint, User $user): void
    {
        $messages = $complaint->messages()->where('user_id', '<>', $user->id)->where('internal', false)
            ->where(function ($query) use ($user) {
                $query->whereHas('recipients', fn ($recipient) => $recipient->where('users.id', $user->id))
                    ->orWhere(function ($legacy) use ($user) {
                        $legacy->whereDoesntHave('recipients')->where(fn ($target) => $target->whereNull('recipient_role')->orWhere('recipient_role', $user->role))
                            ->where(fn ($target) => $target->whereNull('recipient_user_id')->orWhere('recipient_user_id', $user->id));
                    });
            })->get(['id']);

        if ($messages->isEmpty()) {
            return;
        }

        $now = now();
        DB::table('complaint_message_recipients')
            ->whereIn('message_id', $messages->pluck('id'))
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => $now, 'updated_at' => $now]);
        DB::table('complaint_message_reads')->insertOrIgnore(
            $messages->map(fn ($message) => [
                'message_id' => $message->id,
                'user_id' => $user->id,
                'read_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all()
        );
    }
}
if (! function_exists('wcmsClosedComplaintQuery')) {
    function wcmsClosedComplaintQuery(User $user, array $filters = [])
    {
        $query = Complaint::query()->where('status', 'Closed');
        if ($user->role === 'cs') {
            // Follow-up CS yang sudah selesai dianggap masuk Riwayat walau
            // status legacy tiket masih Siap Ditutup.
            $query->orWhere(fn ($completedFollowup) => $completedFollowup->where('status', 'Siap Ditutup')->whereHas('followUps', fn ($followUp) => $followUp->where('status', 'Completed')));
            $query->orWhere(fn ($completedThreeplFollowup) => $completedThreeplFollowup->whereHas('followUps', fn ($followUp) => $followUp->whereNull('parent_follow_up_id')->where('follow_up_source', '3PL')->where('assigned_cs_id', $user->id)->whereHas('children', fn ($child) => $child->where('status', 'Completed'))));
        }

        if ($user->role === '3pl') {
            abort_if($user->vendor_id === null, 403);
            $query->where('vendor_id', $user->vendor_id)
                ->where(fn ($scope) => $scope
                    ->whereHas('assignments', fn ($assignment) => $assignment->where('vendor_id', $user->vendor_id))
                    ->orWhere(fn ($owned) => $owned->where('source', '3PL')->where('created_by', $user->id)));
        } elseif ($user->role === 'cs') {
            // VM tickets are shared tickets: CS can monitor them while active
            // and can see the same record in history after VM Final Close.
            // 3PL tickets remain restricted to the existing CS ownership or
            // explicit follow-up assignment rules.
            $query->where(function ($scope) use ($user) {
                $scope->where('source', 'VM')
                    ->orWhere('created_by', $user->id)
                    ->orWhere('pic_user_id', $user->id)
                    ->orWhere(function ($followup) use ($user) {
                        $followup->whereHas('followUps', function ($request) use ($user) {
                            $request->whereNull('parent_follow_up_id')
                                ->where(function ($source) use ($user) {
                                    $source->where('follow_up_source', 'VM')
                                        ->orWhere(fn ($assigned) => $assigned->where('follow_up_source', '3PL')->where('assigned_cs_id', $user->id)->whereNotNull('cs_assigned_at'));
                                });
                        });
                    });
            });
        }

        if (filled($filters['search'] ?? null)) {
            $term = $filters['search'];
            $query->where(fn ($row) => $row->where('ticket_no', 'like', '%'.$term.'%')
                ->orWhere('waybill_no', 'like', '%'.$term.'%')
                ->orWhere('third_party_waybill', 'like', '%'.$term.'%')
                ->orWhere('category', 'like', '%'.$term.'%'));
        }

        if (filled($filters['month'] ?? null)) {
            $query->whereRaw(wcmsClosingDatePartSql('month').' = ?', [(int) $filters['month']]);
        }

        if (filled($filters['year'] ?? null)) {
            $query->whereRaw(wcmsClosingDatePartSql('year').' = ?', [(int) $filters['year']]);
        }

        return $query;
    }
}
if (! function_exists('wcmsClosingDatePartSql')) {
    function wcmsClosingDatePartSql(string $part): string
    {
        abort_unless(in_array($part, ['month', 'year'], true), 500);
        $date = 'COALESCE(closed_at, updated_at)';

        return DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('".($part === 'month' ? '%m' : '%Y')."', {$date}) AS INTEGER)"
            : strtoupper($part).'('.$date.')';
    }
}
if (! function_exists('wcmsComplaintReportRows')) {
    function wcmsComplaintReportRows(Complaint $complaint): array
    {
        $handling = $complaint->handlings->where('status', 'Submitted')->sortByDesc('version')->first();
        $closedAt = $complaint->closed_at ?? $complaint->updated_at;

        return [
            'No. Tiket' => $complaint->ticket_no,
            'No. Resi Wahana' => $complaint->waybill_no ?: '-',
            'No. Resi 3PL' => $complaint->third_party_waybill ?: '-',
            'Jenis Complaint' => $complaint->category ?: '-',
            'Deskripsi Complaint' => $complaint->description ?: '-',
            'Nama Agen' => $complaint->agent_name ?: '-',
            'ID Agen' => $complaint->agent_id ?: '-',
            'Kota Asal' => $complaint->origin_city ?: $complaint->agent_city ?: '-',
            'Kota Tujuan' => $complaint->destination ?: '-',
            'Status Pengiriman Terakhir' => $complaint->last_status ?: '-',
            'Vendor 3PL' => $complaint->vendor?->name ?: '-',
            'Prioritas' => $complaint->priority ?: '-',
            'Batas SLA' => $complaint->sla_deadline?->format('Y-m-d H:i:s') ?: '-',
            'Hasil Penanganan' => $handling ? (($handling->action_detail ? $handling->action_detail.' · ' : '').$handling->action.($handling->action_other ? ': '.$handling->action_other : '')) : ($complaint->handling_action ?: '-'),
            'Catatan Penanganan 3PL' => $handling?->investigation ?: $complaint->handling_result ?: '-',
            'Riwayat penanganan 3PL' => $complaint->handlings->reject(fn ($entry) => $entry->status === 'Draft')->sortBy('created_at')->map(fn($reply)=>$reply->progress_status ? 'Update '.$reply->progress_status.' · '.($reply->progress_note ?: '-').' · '.($reply->user?->name ?: '3PL').' · '.($reply->created_at?->format('Y-m-d H:i:s') ?: '-') : 'Versi '.$reply->version.' · Tindakan: '.($reply->action_detail ?: '-').' · '.$reply->action.($reply->action_other ? ': '.$reply->action_other : '').' · '.($reply->investigation ?: '-').' · '.(($reply->submitted_at ?: $reply->created_at)?->format('Y-m-d H:i:s') ?: '-'))->implode(' | ') ?: '-',
            'Bukti dan Lampiran' => $complaint->evidences->map(fn($evidence)=>$evidence->title.' ('.($evidence->user?->name ?: 'Pengguna').', '.($evidence->created_at?->format('Y-m-d H:i:s') ?: '-').')')->implode(' | ') ?: '-',
            'Kendala Penanganan' => $handling?->obstacle ?: '-',
            'Catatan VM' => $complaint->review_note ?: $complaint->verification_note ?: '-',
            'Hasil Follow-up Customer' => $complaint->follow_up_result ?: '-',
            'Catatan Final Close' => $complaint->closure?->closing_note ?: '-',
            'Riwayat Final Close' => $complaint->closures->map(fn ($closure) => $closure->closed_at?->format('Y-m-d H:i:s').' · Evaluasi: '.$closure->evaluation.' · Catatan: '.$closure->closing_note)->implode(' | ') ?: '-',
            'Riwayat Status' => $complaint->histories->map(fn ($history) => ($history->created_at?->format('Y-m-d H:i:s') ?: '-').' · '.($history->from_status ? $history->from_status.' → ' : '').$history->to_status.($history->note ? ': '.$history->note : ''))->implode(' | ') ?: '-',
            'Tanggal Complaint' => $complaint->created_at?->format('Y-m-d H:i:s') ?: '-',
            'Tanggal Penanganan' => ($handling?->submitted_at ?? $complaint->submitted_at)?->format('Y-m-d H:i:s') ?: '-',
            'Tanggal Closed' => $closedAt?->format('Y-m-d H:i:s') ?: '-',
            'Status Akhir' => $complaint->status,
        ];
    }
}
if (! function_exists('wcmsCanEditComplaint')) {
    function wcmsCanEditComplaint(Complaint $complaint, User $user): bool
    {
        if ($user->role === 'vm') {
            return in_array($complaint->source, ['CS', 'VM'], true)
                && ((in_array($complaint->status, ['New', 'Baru', 'Menunggu Verifikasi'], true) && $complaint->verified_by === null)
                    || ($complaint->source === 'VM' && $complaint->status === 'Siap Assignment' && ! $complaint->assignments()->exists()));
        }

        if ($user->role === 'cs') {
            return (int) $complaint->created_by === (int) $user->id
                && $complaint->source === 'CS'
                && in_array($complaint->status, ['New', 'Baru', 'Menunggu Verifikasi', 'Perlu Revisi Data'], true)
                && ! $complaint->assignments()->exists();
        }

        return false;
    }
}
if (! function_exists('wcmsCanDeleteComplaint')) {
    function wcmsCanDeleteComplaint(Complaint $complaint, User $user): bool
    {
        $isNew = in_array($complaint->status, ['New', 'Baru'], true)
            && $complaint->verified_by === null
            && $complaint->vendor_id === null
            && $complaint->accepted_at === null
            && $complaint->submitted_at === null
            && ! $complaint->assignments()->exists()
            && ! $complaint->handlings()->exists()
            && ! $complaint->closure()->exists();

        if ($user->role === 'vm') {
            return $isNew && in_array($complaint->source, ['CS', 'VM'], true);
        }

        if ($user->role !== 'cs'
            || $complaint->source !== 'CS'
            || (int) $complaint->created_by !== (int) $user->id
            || ! in_array($complaint->status, ['New', 'Baru', 'Menunggu Verifikasi', 'Perlu Revisi Data', 'Siap Assignment'], true)
            || $complaint->vendor_id !== null
            || $complaint->verified_by !== null
            || $complaint->accepted_at !== null
            || $complaint->submitted_at !== null
            || $complaint->assignments()->exists()
            || $complaint->handlings()->exists()
            || $complaint->evidences()->exists()
            || $complaint->messages()->exists()
            || $complaint->followUps()->exists()
            || $complaint->revisions()->exists()
            || $complaint->activities()->exists()
            || $complaint->histories()->count() > 1
            || $complaint->closure()->exists()) {
            return false;
        }

        return true;
    }
}
Route::get('/',fn()=>auth()->check()?redirect()->route('dashboard'):redirect()->route('login'));
Route::get('/login',function(){
    if (Auth::check()) {
        return redirect()->route('dashboard');
    }

    return Inertia::render('Auth/Login', [
        'loginUrl' => route('login.submit'),
        'usernameLoginAvailable' => Schema::hasColumn('users', 'username'),
    ]);
})->name('login');
Route::post('/login',function(){
    $credentials = request()->validate([
        'login' => ['required','string','max:255'],
        'password' => ['required','string'],
        'remember' => ['nullable','boolean'],
    ]);

    $identifier = trim((string) $credentials['login']);
    $user = User::query()
        ->where('active', true)
        ->where(function ($query) use ($identifier) {
            $query->whereRaw('LOWER(email) = ?', [mb_strtolower($identifier)]);

            if (Schema::hasColumn('users', 'username')) {
                $query->orWhereRaw('LOWER(username) = ?', [mb_strtolower($identifier)]);
            }
        })
        ->first();

    if (! $user || ! in_array($user->role, ['vm', 'cs', '3pl'], true) || ! Hash::check($credentials['password'], $user->password)) {
        throw \Illuminate\Validation\ValidationException::withMessages([
            'login' => __('auth.failed'),
        ]);
    }

    Auth::login($user, (bool) ($credentials['remember'] ?? false));
    request()->session()->regenerate();

    // Use the normal redirect flow so an Inertia form enters the dashboard
    // immediately after one successful submit.
    return redirect()->intended(route('dashboard'));
})->middleware('throttle:10,1')->name('login.submit');
Route::post('/logout',function(){Auth::logout();request()->session()->invalidate();request()->session()->regenerateToken();return redirect('/login');})->middleware('auth')->name('logout');
Route::middleware('auth')->group(function(){
 Route::get('/profile',fn()=>view('profile.edit',['user'=>auth()->user()]))->name('profile.edit');
 Route::patch('/profile',function(){
    $data=request()->validate([
        'name'=>'required|string|max:150',
        'avatar'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        'remove_avatar'=>'nullable|boolean',
    ]);
    $user=auth()->user();
    $oldAvatar=$user->avatar_path;
    $updates=['name'=>$data['name']];
    $removeAvatar=(bool)($data['remove_avatar']??false);
    if(request()->hasFile('avatar')){
        $path=request()->file('avatar')->store('profile-photos','public');
        if(!$path)return back()->withErrors(['avatar'=>'Foto profil gagal disimpan. Silakan coba lagi.'])->withInput();
        $updates['avatar_path']=$path;
    }elseif($removeAvatar){
        $updates['avatar_path']=null;
    }
    $user->update($updates);
    if($oldAvatar&&$user->avatar_path!==$oldAvatar)Storage::disk('public')->delete($oldAvatar);
    return back()->with('ok','Profil berhasil diperbarui.');
 })->name('profile.update');
 Route::post('/profile/password',function(){
    $data=request()->validate([
        'current_password'=>['required','current_password'],
        'password'=>['required','string','min:8','confirmed'],
    ]);
    auth()->user()->update(['password'=>$data['password']]);
    return back()->with('ok','Kata sandi berhasil diperbarui.');
 })->middleware(['role:3pl','throttle:5,1'])->name('profile.password.update');
 Route::get('/dashboard',function(){
    $user=auth()->user();
    abort_unless(in_array($user->role,['vm','cs','3pl'],true),403);
    abort_unless($user->role!=='3pl'||$user->vendor_id!==null,403);
    $scope=Complaint::query();
    if($user->role==='3pl')$scope->where('vendor_id',$user->vendor_id)->whereHas('assignments',fn($assignment)=>$assignment->where('vendor_id',$user->vendor_id))->whereIn('status',['Reopen','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup','Closed']);
    elseif($user->role==='cs')$scope->where(function($visible)use($user){
        // A VM-created complaint is one shared ticket. Keep it in the CS
        // dashboard for the same lifecycle as the CS monitoring queue,
        // including the Closed record used by the history counters.
        $visible->where('source','VM')->orWhere('created_by',$user->id);
    });
    $allScope=clone $scope;

    $periodRule='nullable|in:1,7,30'.($user->role==='vm'?',90':'').',month,previous,custom';
    $filters=request()->validate(['period'=>$periodRule,'from'=>'nullable|required_if:period,custom|date_format:Y-m-d','to'=>'nullable|required_if:period,custom|date_format:Y-m-d|after_or_equal:from']);
    $periodKey=$filters['period']??'30';
    $start=match($periodKey){'1'=>now()->startOfDay(),'7'=>now()->startOfDay()->subDays(6),'90'=>now()->startOfDay()->subDays(89),'month'=>now()->startOfMonth(),'previous'=>now()->subMonthNoOverflow()->startOfMonth(),'custom'=>\Illuminate\Support\Carbon::parse($filters['from'])->startOfDay(),default=>now()->startOfDay()->subDays(29)};
    $end=match($periodKey){'previous'=>now()->subMonthNoOverflow()->endOfMonth(),'custom'=>\Illuminate\Support\Carbon::parse($filters['to'])->endOfDay(),default=>now()->endOfDay()};
    $period=max(1,(int)$start->diffInDays($end)+1);
    $periodLabel=match($periodKey){'1'=>'Hari ini','7'=>'7 hari terakhir','30'=>'30 hari terakhir','90'=>'90 hari terakhir','month'=>'Bulan ini','previous'=>'Bulan sebelumnya','custom'=>$start->format('d M Y').' – '.$end->format('d M Y'),default=>'30 hari terakhir'};
    $scope->whereBetween('created_at',[$start,$end]);

    if($user->role==='cs'){
        $periodScope=(clone $scope)->whereBetween('created_at',[$start,$end]);

        $dailyCounts=(clone $periodScope)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total','day');
        $trend=[];
        for($i=0;$i<$period;$i++){
            $date=$start->copy()->addDays($i);
            $trend[]=['date'=>$date->toDateString(),'label'=>$date->format($period===7?'D':'d M'),'total'=>(int)($dailyCounts[$date->toDateString()]??0)];
        }

        $statusDistribution=(clone $periodScope)
            ->select('status',DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->orderBy('status')
            ->get();
        $topCategories=(clone $periodScope)
            ->select('category',DB::raw('COUNT(*) as total'))
            ->groupBy('category')
            ->orderByDesc('total')
            ->orderBy('category')
            ->limit(5)
            ->get();

        return view('dashboard',[
            'isCsDashboard'=>true,
            'period'=>$period,
            'periodKey'=>$periodKey,
            'periodLabel'=>$periodLabel,
            'fromDate'=>$start->toDateString(),
            'toDate'=>$end->toDateString(),
            'stats'=>[
                'total'=>$periodScope->count(),
                'verification'=>(clone $periodScope)->whereIn('status',['New','Baru','Menunggu Verifikasi'])->whereNull('verified_by')->count(),
                'inProgress'=>(clone $periodScope)->where('status','Dalam Penanganan')->count(),
                'review'=>(clone $periodScope)->where('status','Diajukan untuk Review VM')->count(),
                'followup'=>(clone $periodScope)->where('status','Menunggu Follow-up Customer')->count(),
                'closed'=>(clone $allScope)->where('status','Closed')->whereBetween('closed_at',[$start,$end])->count(),
                'revision'=>(clone $periodScope)->where(fn($revision)=>$revision->whereIn('status',['Perlu Revisi','Revisi Penanganan'])->orWhere(fn($activeRevision)=>$activeRevision->where('status','Dalam Penanganan')->where('threepl_status','Perlu Revisi')))->count(),
                'rejected'=>(clone $periodScope)->where('status','Rejected')->count(),
            ],
            'trend'=>$trend,
            'statusDistribution'=>$statusDistribution,
            'topCategories'=>$topCategories,
                'followUpComplaints'=>Complaint::query()
                ->where(function($q)use($user){$q->where('created_by',$user->id)->orWhere(function($vm){$vm->where('source','VM')->where('status','Menunggu Follow-up Customer');});})
                ->where('status','Menunggu Follow-up Customer')
                ->whereBetween('created_at',[$start,$end])
                ->latest('updated_at')
                ->limit(8)
                ->get(['id','ticket_no','waybill_no','category','status','updated_at']),
        ]);
    }

    if($user->role==='vm'){
        $periodScope=(clone $scope)->whereBetween('created_at',[$start,$end]);
        $dailyCounts=(clone $periodScope)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total','day');
        $trend=[];
        for($i=0;$i<$period;$i++){
            $date=$start->copy()->addDays($i);
            $trend[]=['date'=>$date->toDateString(),'label'=>$date->format($period===7?'D':'d M'),'total'=>(int)($dailyCounts[$date->toDateString()]??0)];
        }
        $statusDistribution=(clone $periodScope)
            ->select('status',DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->orderByDesc('total')
            ->get();
        $slaWarnings=SlaConfiguration::where('active',true)->pluck('warning_hours','priority');
        $addSlaWarningWindow=function($query)use($slaWarnings){
            $query->where(function($window)use($slaWarnings){
                foreach($slaWarnings as $priority=>$hours)$window->orWhere(fn($threshold)=>$threshold->where('priority',$priority)->where('sla_deadline','<=',now()->addHours(max(0,(int)$hours))));
                $window->orWhere(fn($fallback)=>$fallback->whereNull('priority')->where('sla_deadline','<=',now()->addHours(4)));
            });
        };
        $activeVmStatuses=['Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup'];
        $vmActionStatuses=['Menunggu Verifikasi','Siap Assignment','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup'];
        $attentionComplaints=(clone $scope)
            ->whereNotIn('status',['Closed','Rejected'])
            ->where(function($query)use($vmActionStatuses,$addSlaWarningWindow){
                $query->whereIn('status',$vmActionStatuses)
                    ->orWhere(function($sla)use($addSlaWarningWindow){$sla->whereNotNull('sla_deadline');$addSlaWarningWindow($sla);});
            })
            ->with('vendor')
            ->orderByRaw("CASE status WHEN 'Diajukan untuk Review VM' THEN 1 WHEN 'Menunggu Verifikasi' THEN 2 WHEN 'Perlu Revisi' THEN 3 WHEN 'Revisi Penanganan' THEN 3 WHEN 'Menunggu Follow-up Customer' THEN 4 WHEN 'Siap Assignment' THEN 5 WHEN 'Siap Ditutup' THEN 6 ELSE 7 END")
            ->orderByRaw('CASE WHEN sla_deadline IS NULL THEN 1 ELSE 0 END')
            ->orderBy('sla_deadline')
            ->latest('updated_at')
            ->limit(12)
            ->get(['id','ticket_no','waybill_no','category','priority','status','vendor_id','sla_deadline','created_at','updated_at']);
        $recentActivities=ActivityLog::query()
            ->with(['user:id,name,role','complaint:id,ticket_no,status'])
            ->whereIn('action',['complaint_created','sent_to_verification','status_transition','accepted','handling_progress_saved','threepl_status_changed','customer_follow_up_completed','complaint_reopened','complaint_resubmitted','vm_note_saved'])
            ->whereBetween('created_at',[$start,$end])
            ->latest('created_at')
            ->latest('id')
            ->limit(8)
            ->get();

        return view('dashboard',[
            'isCsDashboard'=>false,
            'isVmDashboard'=>true,
            'period'=>$period,
            'periodKey'=>$periodKey,
            'periodLabel'=>$periodLabel,
            'fromDate'=>$start->toDateString(),
            'toDate'=>$end->toDateString(),
            'stats'=>[
                'total'=>$periodScope->count(),
                'verification'=>(clone $scope)->whereIn('status',['New','Baru','Menunggu Verifikasi'])->whereNull('verified_by')->count(),
                'inProgress'=>(clone $scope)->where('status','Dalam Penanganan')->count(),
                'review'=>(clone $scope)->where('status','Diajukan untuk Review VM')->count(),
                'revision'=>(clone $scope)->where(fn($revision)=>$revision->whereIn('status',['Perlu Revisi','Revisi Penanganan'])->orWhere(fn($activeRevision)=>$activeRevision->where('status','Dalam Penanganan')->where('threepl_status','Perlu Revisi')))->count(),
                'followup'=>(clone $scope)->whereIn('status',['Menunggu Follow-up Customer','Menunggu Informasi CS'])->count(),
                'slaWarning'=>(function()use($allScope,$activeVmStatuses,$addSlaWarningWindow,$start,$end){$query=(clone $allScope)->whereIn('status',$activeVmStatuses)->whereNotNull('sla_deadline')->whereBetween('sla_deadline',[$start,$end])->where('sla_deadline','>=',now());$addSlaWarningWindow($query);return $query->count();})(),
                'slaBreach'=>(clone $allScope)->whereIn('status',$activeVmStatuses)->whereNotNull('sla_deadline')->whereBetween('sla_deadline',[$start,$end])->where('sla_deadline','<',now())->count(),
                'closed'=>(clone $allScope)->where('status','Closed')->whereBetween('closed_at',[$start,$end])->count(),
                'rejected'=>(clone $periodScope)->where('status','Rejected')->count(),
            ],
            'trend'=>$trend,
            'statusDistribution'=>$statusDistribution,
            'attentionComplaints'=>$attentionComplaints,
            'recentActivities'=>$recentActivities,
        ]);
    }

    $slaWarnings=SlaConfiguration::where('active',true)->pluck('warning_hours','priority');
    $addSlaWarningWindow=function($query)use($slaWarnings){$query->where(function($window)use($slaWarnings){foreach($slaWarnings as $priority=>$hours)$window->orWhere(fn($threshold)=>$threshold->where('priority',$priority)->where('sla_deadline','<=',now()->addHours(max(0,(int)$hours))));$window->orWhere(fn($fallback)=>$fallback->whereNull('priority')->where('sla_deadline','<=',now()->addHours(4)));});};
    $stats=$user->role==='3pl'
        ? ['total'=>(clone $scope)->count(),'verification'=>(clone $scope)->where('status','Dalam Penanganan')->where(fn($query)=>$query->whereNull('threepl_status')->orWhereIn('threepl_status',['Baru','Baru Ditugaskan','Tugas Diterima','Menunggu Penanganan']))->count(),'handling'=>(clone $scope)->where('status','Dalam Penanganan')->where('threepl_status','Sedang Ditangani')->count(),'review'=>(clone $scope)->where('status','Diajukan untuk Review VM')->count(),'revision'=>(clone $scope)->where(fn($revision)=>$revision->whereIn('status',['Perlu Revisi','Revisi Penanganan'])->orWhere(fn($activeRevision)=>$activeRevision->where('status','Dalam Penanganan')->where('threepl_status','Perlu Revisi')))->count(),'closed'=>(clone $allScope)->where('status','Closed')->whereBetween('closed_at',[$start,$end])->count(),'slaSoon'=>(function()use($allScope,$addSlaWarningWindow,$start,$end){$query=(clone $allScope)->whereNotNull('sla_deadline')->whereBetween('sla_deadline',[$start,$end])->where('sla_deadline','>=',now())->whereNotIn('status',['Closed','Rejected']);$addSlaWarningWindow($query);return $query->count();})(),'slaOverdue'=>(clone $allScope)->whereNotNull('sla_deadline')->whereBetween('sla_deadline',[$start,$end])->where('sla_deadline','<',now())->whereNotIn('status',['Closed','Rejected'])->count()]
        : ['total'=>(clone $scope)->count(),'verification'=>(clone $scope)->where('status','Menunggu Verifikasi')->count(),'handling'=>(clone $scope)->whereIn('status',['Dalam Penanganan','Perlu Revisi','Revisi Penanganan','Diajukan untuk Review VM'])->count(),'closed'=>(clone $scope)->where('status','Closed')->count()];
    $q=(clone $scope)->with('vendor');
    if(request('search'))$q->where(fn($x)=>$x->where('ticket_no','like','%'.request('search').'%')->orWhere('waybill_no','like','%'.request('search').'%'));
    if(request('status'))$q->where('status',request('status'));
    if($user->role==='3pl')$q->whereIn('status',['Reopen','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup']);
    $recentNotifications=$user->role==='3pl'?$user->notifications()->latest()->limit(5)->get():collect();
    $slaComplaints=$user->role==='3pl'?(function()use($scope,$addSlaWarningWindow){$query=(clone $scope)->whereNotNull('sla_deadline')->whereNotIn('status',['Closed','Rejected'])->where(function($due)use($addSlaWarningWindow){$due->where('sla_deadline','<',now())->orWhere(function($soon)use($addSlaWarningWindow){$soon->where('sla_deadline','>=',now());$addSlaWarningWindow($soon);});});return $query->with('assignments')->orderBy('sla_deadline')->limit(5)->get();})():collect();
    $categoryDistribution=$user->role==='3pl'?(clone $scope)->select('category',DB::raw('COUNT(*) as total'))->whereNotNull('category')->groupBy('category')->orderByDesc('total')->limit(8)->get():collect();
    $statusDistribution3pl=$user->role==='3pl'?(clone $scope)->select('status',DB::raw('COUNT(*) as total'))->groupBy('status')->orderByDesc('total')->get():collect();
    $recentActivities=$user->role==='3pl'?ActivityLog::query()->with(['user:id,name,role','complaint:id,ticket_no,vendor_id'])->whereBetween('created_at',[$start,$end])->whereIn('action',['accepted','status_transition','threepl_status_changed','complaint_reopened'])->whereHas('complaint',fn($complaint)=>$complaint->where('vendor_id',$user->vendor_id)->whereHas('assignments',fn($assignment)=>$assignment->where('vendor_id',$user->vendor_id)))->latest('created_at')->limit(8)->get():collect();
    return view('dashboard',['isCsDashboard'=>false,'is3plDashboard'=>$user->role==='3pl','period'=>$period,'periodKey'=>$periodKey,'periodLabel'=>$periodLabel,'fromDate'=>$start->toDateString(),'toDate'=>$end->toDateString(),'categoryDistribution'=>$categoryDistribution,'statusDistribution3pl'=>$statusDistribution3pl,'complaints'=>$q->with(['assignments','handlings'])->latest()->paginate(6)->withQueryString(),'stats'=>$stats,'recentNotifications'=>$recentNotifications,'recentActivities'=>$recentActivities,'slaComplaints'=>$slaComplaints]);
 })->name('dashboard');
 Route::get('/dashboard/export',function(){
    $user=auth()->user();
    abort_unless(in_array($user->role,['vm','cs','3pl'],true),403);
    abort_if($user->role==='3pl'&&$user->vendor_id===null,403);
    $periodRule='nullable|in:1,7,30'.($user->role==='vm'?',90':'').',month,previous,custom';
    $filters=request()->validate(['period'=>$periodRule,'from'=>'nullable|required_if:period,custom|date_format:Y-m-d','to'=>'nullable|required_if:period,custom|date_format:Y-m-d|after_or_equal:from']);
    $key=$filters['period']??'30';
    $start=match($key){'1'=>now()->startOfDay(),'7'=>now()->startOfDay()->subDays(6),'90'=>now()->startOfDay()->subDays(89),'month'=>now()->startOfMonth(),'previous'=>now()->subMonthNoOverflow()->startOfMonth(),'custom'=>\Illuminate\Support\Carbon::parse($filters['from'])->startOfDay(),default=>now()->startOfDay()->subDays(29)};
    $end=match($key){'previous'=>now()->subMonthNoOverflow()->endOfMonth(),'custom'=>\Illuminate\Support\Carbon::parse($filters['to'])->endOfDay(),default=>now()->endOfDay()};
    $query=Complaint::query()->whereBetween('created_at',[$start,$end]);
    if($user->role==='cs')$query->where('created_by',$user->id);
    if($user->role==='3pl')$query->where('vendor_id',$user->vendor_id)->whereHas('assignments',fn($assignment)=>$assignment->where('vendor_id',$user->vendor_id))->whereIn('status',['Reopen','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup','Closed']);
    $tickets=$query->with('vendor')->orderByDesc('created_at')->get();
    $sheet=(new Spreadsheet())->getActiveSheet();
    $sheet->fromArray([['No. Tiket','No. Resi Wahana','No. Resi 3PL','Jenis Complaint','3PL','Status','Prioritas','Deadline SLA','Tanggal Dibuat','Update Terakhir']],null,'A1');
    foreach($tickets as $index=>$ticket){
        $values=[$ticket->ticket_no,$ticket->waybill_no,$ticket->third_party_waybill,$ticket->category,$ticket->vendor?->name,$ticket->status,$ticket->priority,$ticket->sla_deadline?->format('Y-m-d H:i:s'),$ticket->created_at?->format('Y-m-d H:i:s'),$ticket->updated_at?->format('Y-m-d H:i:s')];
        foreach($values as $column=>$value)$sheet->setCellValueExplicit([$column+1,$index+2],(string)($value??''),\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    }
    foreach(range('A','J') as $column)$sheet->getColumnDimension($column)->setAutoSize(true);
    $filename='wcms-dashboard-'.$user->role.'-'.$start->format('Ymd').'-'.$end->format('Ymd').'.xlsx';
    return response()->streamDownload(function()use($sheet){(new Xlsx($sheet->getParent()))->save('php://output');},$filename,['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
 })->name('dashboard.export');
 Route::get('/cities/search',function(){
    $query=request()->validate(['q'=>'required|string|min:1|max:80|not_regex:/[%_]/'])['q'];
    $needle=mb_strtolower(trim($query));
    return response()->json(['data'=>City::query()->where('active',true)->whereRaw('LOWER(name) LIKE ?', ['%'.$needle.'%'])->orderBy('name')->limit(20)->get(['id','name'])]);
 })->middleware('role:cs,vm')->name('cities.search');
 Route::get('/complaints/create',function(){
    $categories=Complaint::complaintCategoriesForRole(auth()->user()->role);
    $data=['categories'=>$categories,'vendors'=>Vendor::query()->where('active',true)->orderBy('name')->get(),'vmTicket'=>null];
    if(auth()->user()->role==='vm'){
        $ticketNo=request()->validate(['ticket_no'=>'nullable|string|max:100'])['ticket_no']??null;
        $data['vmTicket']=$ticketNo?Complaint::with('evidences')->where('ticket_no',$ticketNo)->whereIn('source',['CS','VM'])->whereIn('status',['New','Baru','Menunggu Verifikasi'])->whereNull('verified_by')->first():null;
    }
    return view('complaints.create',$data);
 })->middleware('role:cs,vm')->name('complaints.create');
 Route::get('/complaints/{complaint}/edit',function(Complaint $complaint){
    abort_unless(wcmsCanEditComplaint($complaint,auth()->user()),403);
    $complaint->load('evidences');
    $inputSource=$complaint->inputSource();
    $categories=Complaint::complaintCategoriesForRole($inputSource === 'CS' ? 'cs' : 'vm');
    return view('complaints.edit',['complaint'=>$complaint,'categories'=>$categories,'vendors'=>Vendor::query()->where('active',true)->orderBy('name')->get(),'inputSource'=>$inputSource]);
 })->whereNumber('complaint')->name('complaints.edit')->middleware('role:cs,vm,3pl');
 Route::put('/complaints/{complaint}',function(Complaint $complaint){
    abort_unless(wcmsCanEditComplaint($complaint,auth()->user()),403);
    $inputSource=$complaint->inputSource();
    $isCsForm=$inputSource==='CS';
    $isCsUser=auth()->user()->role==='cs';
    $rules=$isCsForm?[
        'waybill_no'=>'required|string|max:100',
        'third_party_waybill'=>'nullable|string|max:100',
        'recommended_vendor_id'=>'required|integer|exists:vendors,id',
        'agent_name'=>'required|max:150',
        'agent_id'=>'required|max:100',
        'agent_city'=>'required|string|max:150',
        'destination'=>'required|string|max:150',
        'waybill_date'=>'required|date',
        'pic'=>'required|string|max:150',
        'last_status'=>'required|max:150',
        'description'=>'required|max:5000',
    ]:[
        'waybill_no'=>'required|string|max:100',
        'third_party_waybill'=>'required|string|max:100',
        'recommended_vendor_id'=>'required|integer|exists:vendors,id',
        'complaint_location'=>'nullable|string|max:2000',
        'pic_user_id'=>'nullable|integer|exists:users,id',
        'description'=>'required|max:5000',
    ];
    if(!$isCsForm){
        request()->merge(['complaint_location'=>City::canonicalName(request('complaint_location')) ?: trim((string)request('complaint_location'))]);
    }
    else request()->merge(['agent_city'=>trim((string)request('agent_city')),'destination'=>trim((string)request('destination'))]);
    $data=request()->validate($rules+[
        'evidence_title'=>'required_with:evidence_file,evidence_url|nullable|max:200',
        'evidence_description'=>'nullable|max:2000',
        'evidence_file'=>'nullable|file|mimes:jpg,jpeg,png,gif,webp,mp4,webm,mov,pdf,doc,docx|max:51200',
        'evidence_url'=>'nullable|url:http,https|max:2048',
    ]);
    if($isCsForm){
        $data['pic']=trim($data['pic']);
        $data['pic_user_id']=null;
    }elseif(filled($data['pic_user_id']??null)){
        $picUser=User::query()->whereKey($data['pic_user_id'])->where('role','cs')->where('active',true)->first();
        if(!$picUser)throw \Illuminate\Validation\ValidationException::withMessages(['pic_user_id'=>'PIC harus merupakan akun CS yang aktif.']);
        $data['pic_user_id']=$picUser->id;
        $data['pic']=$picUser->name;
    }elseif(!$isCsForm){
        unset($data['pic_user_id'],$data['pic']);
    }
    $evidenceFile=$data['evidence_file']??null;
    $evidenceUrl=$data['evidence_url']??null;
    unset($data['evidence_title'],$data['evidence_description'],$data['evidence_file'],$data['evidence_url']);
    $selectedVendor=Vendor::query()->whereKey($data['recommended_vendor_id']??null)->where('active',true)->first();
    if(!$selectedVendor)throw \Illuminate\Validation\ValidationException::withMessages(['recommended_vendor_id'=>'Pilihan 3PL tidak aktif atau tidak tersedia.']);
    $data['recommended_vendor_selected_at']=now();
    $storedEvidencePath=null;
    try {
        DB::transaction(function()use($complaint,$data,$isCsUser,$evidenceFile,$evidenceUrl,&$storedEvidencePath){
        $complaint=Complaint::whereKey($complaint->id)->lockForUpdate()->firstOrFail();
        abort_unless(wcmsCanEditComplaint($complaint,auth()->user()),403);
        $previousStatus=$complaint->status;
        $returnToVerification=$isCsUser&&$previousStatus==='Perlu Revisi Data';
        $complaint->update($data+($returnToVerification?['status'=>'Menunggu Verifikasi']:[]));
        if($returnToVerification){
            $complaint->revisions()->where('type','data')->where('status','Open')->update(['status'=>'Closed']);
            $complaint->histories()->create([
                'user_id'=>auth()->id(),
                'from_status'=>$previousStatus,
                'to_status'=>'Menunggu Verifikasi',
                'note'=>'Data complaint diperbarui oleh CS dan dikirim kembali untuk verifikasi.',
            ]);
        }else{
            $complaint->histories()->create([
                'user_id'=>auth()->id(),
                'from_status'=>$previousStatus,
                'to_status'=>$complaint->status,
                'note'=>'Data complaint diperbarui oleh '.strtoupper(auth()->user()->role).'.',
            ]);
            \App\Models\ActivityLog::create([
                'complaint_id'=>$complaint->id,
                'user_id'=>auth()->id(),
                'action'=>'complaint_data_updated',
                'details'=>'Data complaint diperbarui oleh '.strtoupper(auth()->user()->role).'.',
            ]);
        }
        if($evidenceFile||$evidenceUrl){
            $storedEvidencePath=$evidenceFile?->store('evidence','public');
            if($evidenceFile&&! $storedEvidencePath){
                throw new \RuntimeException('File bukti gagal disimpan.');
            }
            $complaint->evidences()->create([
                'user_id'=>auth()->id(),
                'title'=>request('evidence_title'),
                'description'=>request('evidence_description'),
                'path'=>$storedEvidencePath,
                'url'=>$evidenceUrl,
            ]);
        }
        });
    } catch (\Throwable $exception) {
        if($storedEvidencePath){
            Storage::disk('public')->delete($storedEvidencePath);
        }
        throw $exception;
    }
    return redirect()->route($isCsUser ? 'complaints.monitoring' : 'complaints.list')->with('ok','Data complaint berhasil diperbarui.');
 })->whereNumber('complaint')->name('complaints.update')->middleware('role:cs,vm,3pl');
 Route::delete('/complaints/{complaint}',function(Complaint $complaint){
    abort_unless(wcmsCanDeleteComplaint($complaint,auth()->user()),403,'Tiket yang sudah masuk proses verifikasi atau memiliki riwayat penanganan tidak dapat dihapus.');
    $evidencePaths=[];
    DB::transaction(function()use($complaint,&$evidencePaths){
        $lockedComplaint=Complaint::whereKey($complaint->id)->lockForUpdate()->firstOrFail();
        abort_unless(wcmsCanDeleteComplaint($lockedComplaint,auth()->user()),403,'Tiket yang sudah masuk proses verifikasi atau memiliki riwayat penanganan tidak dapat dihapus.');
        $evidencePaths=$lockedComplaint->evidences()->whereNotNull('path')->pluck('path')->all();
        DB::table('notifications')->where('data->complaint_id',$lockedComplaint->id)->delete();
        $lockedComplaint->activities()->delete();
        $lockedComplaint->delete();
    });
    if($evidencePaths)Storage::disk('public')->delete($evidencePaths);
    return redirect()->route(auth()->user()->role==='cs' ? 'complaints.monitoring' : 'complaints.list')->with('ok','Tiket '.$complaint->ticket_no.' dan data terkait berhasil dihapus.');
 })->whereNumber('complaint')->name('complaints.destroy')->middleware('role:cs,vm,3pl');
 Route::post('/complaints',function(\App\Services\ComplaintIdentityService $identity){
    $resolveCsPic=function($picId,bool $required=false):?User{
        if(!filled($picId)){
            if($required)throw \Illuminate\Validation\ValidationException::withMessages(['pic_user_id'=>'PIC dari akun staf CS wajib dipilih.']);
            return null;
        }
        $pic=User::query()->whereKey($picId)->where('role','cs')->where('active',true)->first();
        if(!$pic)throw \Illuminate\Validation\ValidationException::withMessages(['pic_user_id'=>'PIC harus merupakan akun CS yang aktif.']);
        return $pic;
    };
    if(auth()->user()->role==='vm'){
        $ticket=request()->validate(['ticket_no'=>'nullable|string|max:100'])['ticket_no']??null;
        $evidenceData=request()->validate([
            'evidence_title'=>'required_with:evidence_file,evidence_url|nullable|string|max:200',
            'evidence_description'=>'nullable|string|max:2000',
            'evidence_file'=>'nullable|file|mimes:jpg,jpeg,png,gif,webp,mp4,webm,mov,pdf,doc,docx|max:51200',
            'evidence_url'=>'nullable|url:http,https|max:2048',
        ]);
        $evidenceFile=$evidenceData['evidence_file']??null;
        $evidenceUrl=$evidenceData['evidence_url']??null;
        $evidenceTitle=$evidenceData['evidence_title']??'Bukti Keluhan';
        $evidenceDescription=$evidenceData['evidence_description']??null;
        $storedEvidencePath=null;
        $saveEvidence=function(Complaint $target)use($evidenceFile,$evidenceUrl,$evidenceTitle,$evidenceDescription,&$storedEvidencePath){
            if(!$evidenceFile&&!$evidenceUrl)return;
            $storedEvidencePath=$evidenceFile?->store('evidence','public');
            if($evidenceFile&&!$storedEvidencePath)throw new \RuntimeException('File bukti gagal disimpan.');
            $target->evidences()->create([
                'user_id'=>auth()->id(),
                'title'=>$evidenceTitle,
                'description'=>$evidenceDescription,
                'path'=>$storedEvidencePath,
                'url'=>$evidenceUrl,
            ]);
        };
        if(!$ticket){
            request()->merge([
                'complaint_location'=>City::canonicalName(request('complaint_location')) ?: trim((string)request('complaint_location')),
            ]);
            $data=request()->validate([
                'waybill_no'=>'required|string|max:100',
                'third_party_waybill'=>'required|string|max:100',
                'recommended_vendor_id'=>'required|integer|exists:vendors,id',
                'category'=>'nullable|in:'.implode(',',Complaint::complaintCategoriesForRole(auth()->user()->role)),
                'complaint_location'=>'required|string|max:2000',
                'description'=>'required|string|max:5000',
                'pic_user_id'=>'nullable|integer|exists:users,id',
            ]);
            $picUser=$resolveCsPic($data['pic_user_id']??null);
            $data['category']=\App\Services\ComplaintIdentityService::canonicalCategory($data['category']??Complaint::UNCLASSIFIED_CATEGORY);
            if($picUser){$data['pic_user_id']=$picUser->id;$data['pic']=$picUser->name;}
            else unset($data['pic_user_id']);
            $recommendedVendor=Vendor::query()->whereKey($data['recommended_vendor_id'])->where('active',true)->first();
            if(!$recommendedVendor)throw \Illuminate\Validation\ValidationException::withMessages(['recommended_vendor_id'=>'Pilihan 3PL tidak aktif atau tidak tersedia.']);
            $data['recommended_vendor_selected_at']=now();
            try{
                $complaint=DB::transaction(function()use($data,$saveEvidence,$recommendedVendor,$identity){
                    $identityResult=$identity->resolveOrReserve($data['waybill_no'],$data['category']);
                    if(!$identityResult['created']) return $identityResult['complaint'];
                    $complaint=Complaint::create($data+[
                        'ticket_no'=>wcmsTicketNumber('VM'),
                        'created_by'=>auth()->id(),
                        'source'=>'VM',
                        'status'=>'New',
                    ]);
                    $identity->bind($identityResult['identity_key_id'],$complaint);
                    $complaint->histories()->create(['user_id'=>auth()->id(),'to_status'=>$complaint->status,'note'=>'Tiket baru dibuat oleh VM.']);
                    ActivityLog::create(['complaint_id'=>$complaint->id,'user_id'=>auth()->id(),'action'=>'complaint_created','details'=>'Tiket dibuat langsung oleh VM melalui input manual dengan pilihan 3PL '.$recommendedVendor->name.' ('.$recommendedVendor->code.').']);
                    $saveEvidence($complaint);
                    app(\App\Services\ComplaintIntakeNotificationService::class)->notifyVerifiers($complaint);
                    return $complaint;
                });
            }catch(\Throwable $exception){
                if($storedEvidencePath)Storage::disk('public')->delete($storedEvidencePath);
                throw $exception;
            }
            // Tiket baru yang benar-benar dibuat VM langsung dibuka pada form
            // Verifikasi & Assignment. Jika input VM hanya menghubungkan ke
            // tiket lama (misalnya tiket milik CS), workflow tiket lama tetap
            // dipertahankan dan tidak dipaksa masuk ke form VM.
            if($complaint->source==='VM' && $complaint->verified_by===null && in_array($complaint->status,['New','Baru','Menunggu Verifikasi'],true)){
                return redirect()->route('complaints.show',$complaint)->with('ok','Tiket '.$complaint->ticket_no.' berhasil disimpan. Lanjutkan Verifikasi dan Assignment.');
            }
            return redirect()->route('complaints.list')->with('ok','Nomor resi sudah terhubung ke tiket '.$complaint->ticket_no.'.');
        }
        $complaint=Complaint::where('ticket_no',$ticket)->firstOrFail();
        abort_unless(wcmsCanEditComplaint($complaint,auth()->user()),403,'Tiket tidak lagi menunggu data VM. Muat ulang daftar tiket.');
        request()->merge(['complaint_location'=>City::canonicalName(request('complaint_location')) ?: (trim((string)request('complaint_location')) ?: $complaint->complaint_location)]);
        $data=request()->validate([
            'waybill_no'=>'required|string|max:100',
            'third_party_waybill'=>'required|string|max:100',
            'recommended_vendor_id'=>'nullable|integer|exists:vendors,id',
            'complaint_location'=>'required|string|max:2000',
            'description'=>'required|string|max:5000',
            'category'=>'nullable|in:'.implode(',',Complaint::complaintCategoriesForRole(auth()->user()->role)),
            'pic_user_id'=>'nullable|integer|exists:users,id',
        ]);
        $picUser=$resolveCsPic($data['pic_user_id']??null);
        if (filled($data['category'] ?? null)) {
            $data['category']=\App\Services\ComplaintIdentityService::canonicalCategory($data['category']);
        } else {
            unset($data['category']);
        }
        if($picUser){$data['pic_user_id']=$picUser->id;$data['pic']=$picUser->name;}
        else unset($data['pic_user_id'],$data['pic']);
        if(filled($data['recommended_vendor_id']??null)){
            $recommendedVendor=Vendor::query()->whereKey($data['recommended_vendor_id'])->where('active',true)->first();
            if(!$recommendedVendor)throw \Illuminate\Validation\ValidationException::withMessages(['recommended_vendor_id'=>'Pilihan 3PL tidak aktif atau tidak tersedia.']);
            $data['recommended_vendor_selected_at']=now();
        }
        try{
            DB::transaction(function()use($complaint,$data,$saveEvidence){
                $locked=Complaint::whereKey($complaint->id)->lockForUpdate()->firstOrFail();
                abort_unless(wcmsCanEditComplaint($locked,auth()->user()),409,'Tiket sudah berubah. Muat ulang daftar tiket VM.');
                $previousRecommendedVendorId=$locked->recommended_vendor_id;
                $locked->update($data);
                $locked->histories()->create(['user_id'=>auth()->id(),'from_status'=>$locked->status,'to_status'=>$locked->status,'note'=>'Data resi dan keluhan dilengkapi oleh VM.']);
                ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>auth()->id(),'action'=>'complaint_data_updated','details'=>'Data tiket dilengkapi VM melalui input manual.']);
                if($locked->wasChanged('recommended_vendor_id')){
                    $previousVendor=Vendor::query()->find($previousRecommendedVendorId);
                    $selectedVendor=Vendor::query()->find($locked->recommended_vendor_id);
                    ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>auth()->id(),'action'=>'recommended_vendor_changed','details'=>'Pilihan 3PL diperbarui VM dari '.($previousVendor?->name ?: 'belum dipilih').' menjadi '.($selectedVendor?->name ?: 'belum dipilih').'.']);
                }
                $saveEvidence($locked);
            });
        }catch(\Throwable $exception){
            if($storedEvidencePath)Storage::disk('public')->delete($storedEvidencePath);
            throw $exception;
        }
        return redirect()->route('complaints.show',$complaint)->with('ok','Data VM untuk tiket '.$ticket.' berhasil disimpan. Lanjutkan verifikasi dan assignment.');
    }
    $data=request()->validate([
        'waybill_no'=>'required|string|max:100',
        'third_party_waybill'=>'nullable|string|max:100',
        'recommended_vendor_id'=>'required|integer|exists:vendors,id',
        'agent_name'=>'required|max:150',
        'agent_id'=>'required|max:100',
        'agent_city'=>'required|string|max:150',
        'destination'=>'required|string|max:150',
        'waybill_date'=>'required|date',
        'pic'=>'required|string|max:150',
        'last_status'=>'required|max:150',
        'description'=>'required|max:5000',
        'category'=>'nullable|in:'.implode(',',Complaint::complaintCategoriesForRole(auth()->user()->role)),
        'complaint_location'=>'nullable|max:2000',
        'evidence_title'=>'required_with:evidence_file,evidence_url|nullable|max:200',
        'evidence_description'=>'nullable|max:2000',
        'evidence_file'=>'nullable|file|mimes:jpg,jpeg,png,gif,webp,mp4,webm,mov,pdf,doc,docx|max:51200',
        'evidence_url'=>'nullable|url:http,https|max:2048',
    ]);
    $data['agent_city']=City::resolveName($data['agent_city']);
    $data['destination']=City::resolveName($data['destination']);
    $data['pic']=trim($data['pic']);
    $data['pic_user_id']=null;
    $data['category']=\App\Services\ComplaintIdentityService::canonicalCategory($data['category']??Complaint::UNCLASSIFIED_CATEGORY);
    $recommendedVendor=Vendor::query()->whereKey($data['recommended_vendor_id'])->where('active',true)->first();
    if(!$recommendedVendor)throw \Illuminate\Validation\ValidationException::withMessages(['recommended_vendor_id'=>'Pilihan 3PL tidak aktif atau tidak tersedia.']);
    $data['recommended_vendor_selected_at']=now();
    $evidenceFile=$data['evidence_file']??null;
    $evidenceUrl=$data['evidence_url']??null;
    $evidenceTitle=$data['evidence_title']??'Bukti Keluhan';
    $evidenceDescription=$data['evidence_description']??null;
    unset($data['evidence_file'],$data['evidence_url'],$data['evidence_title'],$data['evidence_description']);
    $data+=['created_by'=>auth()->id(),'source'=>'CS','status'=>'New'];
    $storedEvidencePath=null;
    try{
        $complaint=DB::transaction(function()use($data,$evidenceFile,$evidenceUrl,$evidenceTitle,$evidenceDescription,&$storedEvidencePath,$recommendedVendor,$identity){
            $identityResult=$identity->resolveOrReserve($data['waybill_no'],$data['category']);
            if(!$identityResult['created']) {
                ActivityLog::create(['complaint_id'=>$identityResult['complaint']->id,'user_id'=>auth()->id(),'action'=>'complaint_linked','details'=>'Laporan CS digabungkan ke tiket yang sudah ada berdasarkan resi dan jenis keluhan.']);
                return $identityResult['complaint'];
            }
            $complaint=Complaint::create($data+['ticket_no'=>wcmsTicketNumber('CS')]);
            $identity->bind($identityResult['identity_key_id'],$complaint);
            $complaint->histories()->create(['user_id'=>auth()->id(),'to_status'=>$complaint->status,'note'=>'Tiket baru dibuat oleh CS.']);
            ActivityLog::create(['complaint_id'=>$complaint->id,'user_id'=>auth()->id(),'action'=>'complaint_created','details'=>'Tiket dibuat oleh CS dengan rekomendasi 3PL '.$recommendedVendor->name.' ('.$recommendedVendor->code.').']);
            if($evidenceFile||$evidenceUrl){
                $storedEvidencePath=$evidenceFile?->store('evidence','public');
                if($evidenceFile&&!$storedEvidencePath)throw new \RuntimeException('Bukti keluhan gagal disimpan.');
                $complaint->evidences()->create(['user_id'=>auth()->id(),'title'=>$evidenceTitle,'description'=>$evidenceDescription,'path'=>$storedEvidencePath,'url'=>$evidenceUrl]);
            }
            app(\App\Services\ComplaintIntakeNotificationService::class)->notifyVerifiers($complaint);
            return $complaint;
        });
    }catch(\Throwable $exception){
        if($storedEvidencePath)Storage::disk('public')->delete($storedEvidencePath);
        throw $exception;
    }
    return redirect()->route(auth()->user()->role==='cs' ? 'complaints.monitoring' : 'complaints.list')->with('ok','Tiket '.$complaint->ticket_no.' berhasil disimpan.');
 })->middleware('role:cs,vm')->name('complaints.store');
 Route::get('/complaints/template/excel',function(){
    abort_unless(class_exists(\ZipArchive::class),503,'Ekstensi PHP ZIP belum aktif. Aktifkan extension=zip agar template Excel dapat dibuat.');
    $isCs=auth()->user()->role==='cs';
    $headers=$isCs ? array_keys(\App\Services\ComplaintCsvFormat::CS_HEADER_FIELDS) : array_keys(\App\Services\VmComplaintCsvImportService::HEADER_FIELDS);
    $spreadsheet=new Spreadsheet();
    $sheet=$spreadsheet->getActiveSheet();
    $sheet->setTitle($isCs?'Input CS':'Input VM');
    foreach($headers as $index=>$header){
        $column=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index+1);
        $sheet->setCellValueExplicit($column.'1',$header,\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->getColumnDimension($column)->setWidth(in_array($header,['Keluhan *','Deskripsi / Keluhan'],true)?42:max(18,min(32,mb_strlen($header)+5)));
        $sheet->getStyle($column.'2:'.$column.'501')->getNumberFormat()->setFormatCode('@');
    }
    $lastColumn=$sheet->getHighestColumn();
    $sheet->getStyle('A1:'.$lastColumn.'1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle('A1:'.$lastColumn.'1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FF2458C6');
    $sheet->getStyle('A1:'.$lastColumn.'1')->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
    $sheet->getRowDimension(1)->setRowHeight(28);
    $sheet->freezePane('A2');
    $sheet->setAutoFilter('A1:'.$lastColumn.'501');
    if(array_key_exists('recommended_vendor_name', $isCs ? \App\Services\ComplaintCsvFormat::CS_HEADER_FIELDS : \App\Services\VmComplaintCsvImportService::HEADER_FIELDS)){
        $vendorNames=Vendor::query()->where('active',true)->orderBy('name')->pluck('name')->values();
        if($vendorNames->isNotEmpty()){
            $vendorSheet=$spreadsheet->createSheet();
            $vendorSheet->setTitle('Referensi 3PL');
            $vendorSheet->setCellValueExplicit('A1','Nama 3PL Aktif',\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            foreach($vendorNames as $index=>$name)$vendorSheet->setCellValueExplicit('A'.($index+2),$name,\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $vendorSheet->getColumnDimension('A')->setAutoSize(true);
            $spreadsheet->addNamedRange(new \PhpOffice\PhpSpreadsheet\NamedRange('Active3PLNames',$vendorSheet,'$A$2:$A$'.($vendorNames->count()+1)));
            $vendorSheet->setSheetState(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::SHEETSTATE_HIDDEN);
            $vendorColumn=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(array_search('recommended_vendor_name',array_values(\App\Services\ComplaintCsvFormat::CS_HEADER_FIELDS),true)+1);
            for($row=2;$row<=501;$row++){
                $validation=$sheet->getCell($vendorColumn.$row)->getDataValidation();
                $validation->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
                $validation->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
                $validation->setAllowBlank(false);
                $validation->setShowErrorMessage(true);
                $validation->setErrorTitle('Nama 3PL tidak terdaftar');
                $validation->setError('Pilih Nama 3PL dari daftar akun aktif.');
                $validation->setFormula1('=Active3PLNames');
            }
        }
    }
    $guide=$spreadsheet->createSheet();$guide->setTitle('Petunjuk');
    $guide->fromArray([['Petunjuk pengisian template complaint'],['Isi data pada sheet '.($isCs?'Input CS':'Input VM').'; jangan mengubah nama atau urutan header.'],['Gunakan satu baris untuk satu tiket. Maksimal 500 baris data dan ukuran file 5 MB.'],['No. Resi Wahana','000012345678'],['ID Agen','0000192'],['Tanggal Resi Dibuat','2026-11-04'],['Nama 3PL',Vendor::query()->where('active',true)->orderBy('name')->value('name') ?: 'Pilih vendor aktif'],['Preview akan menampilkan baris valid dan kesalahan sebelum data disimpan.']],null,'A1');
    $guide->getColumnDimension('A')->setWidth(78);$guide->getColumnDimension('B')->setWidth(36);$guide->getStyle('A1:B1')->getFont()->setBold(true);
    $spreadsheet->setActiveSheetIndex(0);
    $filename=$isCs?'template-input-complaint-cs.xlsx':'template-input-complaint-vm.xlsx';
    return response()->streamDownload(function()use($spreadsheet){(new Xlsx($spreadsheet))->save('php://output');},$filename,[
        'Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ]);
 })->middleware('role:cs,vm')->name('complaints.template');
 Route::get('/complaints/template/csv',function(){
    $headers=auth()->user()->role==='cs'
        ? \App\Services\ComplaintCsvFormat::csHeaders()
        : \App\Services\VmComplaintCsvImportService::headers();
    return response()->streamDownload(function()use($headers){
        $output=fopen('php://output','w');
        fwrite($output,"\xEF\xBB\xBF");
        fputcsv($output,$headers,',','"','');
        fclose($output);
    },'template-input-complaint-'.auth()->user()->role.'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
 })->middleware('role:cs,vm')->name('complaints.template.csv');
 Route::post('/complaints/import',function(){
    $isCsv=request()->hasFile('csv');
    $uploadField=request()->hasFile('csv')?'csv':'excel_file';
    $file=request()->validate([$uploadField=>['required','file','extensions:'.($isCsv?'csv':'xlsx,xls'),'max:5120']])[$uploadField];
    if($isCsv){
        $ignoredBlankRows=0;
        try{
            if(auth()->user()->role==='vm')$rows=app(\App\Services\VmComplaintCsvImportService::class)->preview($file->getRealPath());
            else $rows=app(\App\Services\CsComplaintCsvImportService::class)->preview($file->getRealPath(),$ignoredBlankRows);
        }catch(\Illuminate\Validation\ValidationException $exception){
            throw \Illuminate\Validation\ValidationException::withMessages([
                'csv'=>implode(' ',\Illuminate\Support\Arr::flatten($exception->errors())),
            ]);
        }
        $sessionKey=auth()->user()->role==='vm'?'vm_excel_imports':'cs_excel_imports';
        $token=bin2hex(random_bytes(24));
        session()->put($sessionKey.'.'.$token,['user_id'=>auth()->id(),'rows'=>$rows,'format'=>'csv','ignored_blank_rows'=>$ignoredBlankRows]);
        return view('complaints.import-preview',['rows'=>$rows,'token'=>$token,'result'=>null,'importFormat'=>'CSV','ignoredBlankRows'=>$ignoredBlankRows]);
    }
    if(auth()->user()->role==='vm'){
        if(!in_array(strtolower($file->getClientOriginalExtension()),['xlsx','xls'],true)){
            return back()->withErrors(['excel_file'=>'File harus menggunakan ekstensi .xlsx atau .xls.']);
        }

        $rows=app(\App\Services\VmComplaintExcelImportService::class)->preview($file->getRealPath());
        $token=bin2hex(random_bytes(24));
        session()->put('vm_excel_imports.'.$token,['user_id'=>auth()->id(),'rows'=>$rows]);

        return view('complaints.import-preview',[
            'rows'=>$rows,
            'token'=>$token,
            'result'=>null,
        ]);
    }

    if(!in_array(strtolower($file->getClientOriginalExtension()),['xlsx','xls'],true)) return back()->withErrors(['excel_file'=>'File harus menggunakan ekstensi .xlsx atau .xls.']);
    $ignoredBlankRows=0;
    $rows=app(\App\Services\CsComplaintExcelImportService::class)->preview($file->getRealPath(),$ignoredBlankRows);
    $token=bin2hex(random_bytes(24));
    session()->put('cs_excel_imports.'.$token,['user_id'=>auth()->id(),'rows'=>$rows,'ignored_blank_rows'=>$ignoredBlankRows]);
    return view('complaints.import-preview',['rows'=>$rows,'token'=>$token,'result'=>null,'ignoredBlankRows'=>$ignoredBlankRows]);

 })->middleware('role:cs,vm')->name('complaints.import');
 Route::get('/complaints/import/errors/{token}',function(string $token){
    $vmPreview=session()->get('vm_excel_imports.'.$token);
    $csPreview=session()->get('cs_excel_imports.'.$token);
    $csReport=session()->get('complaint_excel_errors.'.$token);
    abort_unless((is_array($vmPreview)&&($vmPreview['user_id']??null)===auth()->id())||(is_array($csPreview)&&($csPreview['user_id']??null)===auth()->id())||(is_array($csReport)&&($csReport['user_id']??null)===auth()->id()),404);
    $spreadsheet=new Spreadsheet();
    $sheet=$spreadsheet->getActiveSheet();
    $sheet->setTitle('Laporan Error');
    $sheet->fromArray(['Baris','Data','Kesalahan'],null,'A1');
    $errors=[];
    if($vmPreview){
        foreach($vmPreview['rows'] as $row)if(empty($row['valid']))$errors[]=[$row['row_number'],json_encode($row['values'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),implode(' | ',$row['errors']??[])];
    }elseif($csPreview){
        foreach($csPreview['rows'] as $row)if(empty($row['valid']))$errors[]=[$row['row_number'],json_encode($row['values'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),implode(' | ',$row['errors']??[])];
    }else{
        foreach($csReport['errors'] as $error){preg_match('/^Baris (\d+):\s*(.*)$/u',$error,$matches);$errors[]=[$matches[1]??'-','',$matches[2]??$error];}
    }
    if($errors)$sheet->fromArray($errors,null,'A2');
    foreach(['A'=>12,'B'=>64,'C'=>64] as $column=>$width)$sheet->getColumnDimension($column)->setWidth($width);
    $sheet->getStyle('A1:C1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle('A1:C1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FF2458C6');
    $sheet->getStyle('A1:C'.max(1,count($errors)+1))->getAlignment()->setWrapText(true)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP);
    $sheet->freezePane('A2');
    return response()->streamDownload(function()use($spreadsheet){(new Xlsx($spreadsheet))->save('php://output');},'laporan-error-import-'.now()->format('Ymd-His').'.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
 })->middleware('role:cs,vm,3pl')->name('complaints.import.errors');
 Route::post('/complaints/import/confirm',function(){
    if(auth()->user()->role==='cs'){
        $token=request()->validate(['token'=>'required|string|size:48'])['token'];
        $preview=session()->get('cs_excel_imports.'.$token);
        abort_unless(is_array($preview)&&($preview['user_id']??null)===auth()->id(),404);
        $rows=$preview['rows'];
        $ignoredBlankRows=(int)($preview['ignored_blank_rows']??0);
        $validRows=array_values(array_filter($rows,fn($row)=>($row['valid']??false)===true));
        if($validRows===[])return view('complaints.import-preview',['rows'=>$rows,'token'=>$token,'result'=>null,'ignoredBlankRows'=>$ignoredBlankRows,'databaseError'=>'Tidak ada baris valid untuk disimpan. Perbaiki baris bermasalah lalu unggah ulang.']);
        try{
            DB::transaction(function()use($validRows){
                $identity=app(\App\Services\ComplaintIdentityService::class);
                foreach($validRows as $row){
                    $data=$row['values'];
                    $recommendedVendor=Vendor::query()->whereKey($data['recommended_vendor_id']??null)->where('active',true)->lockForUpdate()->first();
                    if(filled($data['recommended_vendor_name']??null) && filled($data['third_party_waybill']??null) && !$recommendedVendor)throw \Illuminate\Validation\ValidationException::withMessages(['excel'=>'Baris '.$row['row_number'].': Nama 3PL tidak lagi aktif. Impor dibatalkan dan tidak ada data yang disimpan.']);
                    $data['pic_user_id'] = null;
                    unset($data['recommended_vendor_name'],$data['recommended_vendor_id']);
                    $data['recommended_vendor_id']=$recommendedVendor?->id;
                    if($recommendedVendor)$data['recommended_vendor_selected_at']=now();
                    $data['category']=\App\Services\ComplaintIdentityService::canonicalCategory($data['category']??Complaint::UNCLASSIFIED_CATEGORY);
                    $data['third_party_waybill']=filled($data['third_party_waybill']??null)?trim((string)$data['third_party_waybill']):null;
                    $identityResult=$identity->resolveOrReserve($data['waybill_no'],$data['category']);
                    if(!$identityResult['created']) {
                        ActivityLog::create(['complaint_id'=>$identityResult['complaint']->id,'user_id'=>auth()->id(),'action'=>'complaint_linked','details'=>'Laporan CS melalui impor Excel digabungkan ke tiket yang sudah ada berdasarkan resi dan jenis keluhan.']);
                        continue;
                    }
                    $complaint=Complaint::create($data+['ticket_no'=>wcmsTicketNumber('CS'),'created_by'=>auth()->id(),'source'=>'CS','status'=>'New']);
                    $identity->bind($identityResult['identity_key_id'],$complaint);
                    $complaint->histories()->create(['user_id'=>auth()->id(),'to_status'=>$complaint->status,'note'=>'Tiket dibuat melalui impor Excel CS.']);
                    ActivityLog::create(['complaint_id'=>$complaint->id,'user_id'=>auth()->id(),'action'=>'complaint_created','details'=>$recommendedVendor ? 'Tiket dibuat melalui impor Excel CS dengan rekomendasi 3PL '.$recommendedVendor->name.' ('.$recommendedVendor->code.').' : 'Tiket dibuat melalui impor Excel CS tanpa rekomendasi 3PL.']);
                    app(\App\Services\ComplaintIntakeNotificationService::class)->notifyVerifiers($complaint);
                }
            });
        }catch(\Illuminate\Validation\ValidationException $exception){
            return view('complaints.import-preview',['rows'=>$rows,'token'=>$token,'result'=>null,'ignoredBlankRows'=>$ignoredBlankRows,'databaseError'=>implode(' ',\Illuminate\Support\Arr::flatten($exception->errors()))]);
        }catch(\Throwable $exception){
            report($exception);
            return view('complaints.import-preview',['rows'=>$rows,'token'=>$token,'result'=>null,'ignoredBlankRows'=>$ignoredBlankRows,'databaseError'=>'Impor dibatalkan karena penyimpanan gagal. Tidak ada data yang disimpan. Periksa kembali lalu coba lagi.']);
        }
        session()->forget('cs_excel_imports.'.$token);
        $invalidRows=array_values(array_filter($rows,fn($row)=>($row['valid']??false)!==true));
        $message='Import selesai: '.count($validRows).' berhasil, '.count($invalidRows).' gagal.';
        $redirect=redirect()->route('complaints.monitoring')->with('ok',$message);
        if($invalidRows){
            $errorToken=bin2hex(random_bytes(24));
            session()->put('cs_excel_imports.'.$errorToken,['user_id'=>auth()->id(),'rows'=>$rows]);
            $redirect->with('import_error_report_token',$errorToken);
        }
        return $redirect;
    }
    abort_unless(auth()->user()->role==='vm',403);
    $token=request()->validate(['token'=>'required|string|size:48'])['token'];
    $preview=session()->get('vm_excel_imports.'.$token);
    abort_unless(is_array($preview)&&($preview['user_id']??null)===auth()->id(),404);

    $rows=$preview['rows'];
    $validRows=array_values(array_filter($rows,fn($row)=>($row['valid']??false)===true));
    $invalidRows=array_values(array_filter($rows,fn($row)=>($row['valid']??false)!==true));
    if(count($validRows)!==count($rows))return view('complaints.import-preview',['rows'=>$rows,'token'=>$token,'result'=>null,'databaseError'=>'Masih ada baris tidak valid, duplikat, atau sudah lengkap. Perbaiki file Excel dan unggah ulang; tidak ada data yang disimpan.']);
    try{
        DB::transaction(function()use($validRows){
            $identity=app(\App\Services\ComplaintIdentityService::class);
            foreach($validRows as $row){
                $values=$row['values'];
                if(empty($row['complaint_id'])){
                    $vendor=Vendor::query()->whereKey($values['recommended_vendor_id']??null)->where('active',true)->lockForUpdate()->first();
                    if(filled($values['recommended_vendor_name']??null) && !$vendor)throw \Illuminate\Validation\ValidationException::withMessages(['excel'=>'Baris '.$row['row_number'].': Nama 3PL tidak lagi aktif. Impor dibatalkan.']);
                    $complaint=Complaint::create([
                        'ticket_no'=>wcmsTicketNumber('VM'),
                        'waybill_no'=>$values['waybill_no'],
                        'third_party_waybill'=>$values['third_party_waybill']?:null,
                        'complaint_location'=>$values['complaint_location'],
                        'category'=>\App\Services\ComplaintIdentityService::canonicalCategory($values['category']??Complaint::UNCLASSIFIED_CATEGORY),
                        'description'=>$values['description'],
                        'recommended_vendor_id'=>$vendor?->id,
                        ...($vendor ? ['recommended_vendor_selected_at'=>now()] : []),
                        'created_by'=>auth()->id(),
                        'source'=>'VM',
                        'status'=>'New',
                    ]);
                    $identityResult=$identity->resolveOrReserve($values['waybill_no'],$complaint->category);
                    if(!$identityResult['created']) { $complaint->delete(); continue; }
                    $identity->bind($identityResult['identity_key_id'],$complaint);
                    $complaint->histories()->create(['user_id'=>auth()->id(),'to_status'=>$complaint->status,'note'=>'Tiket baru dibuat oleh VM melalui impor Excel.']);
                    ActivityLog::create(['complaint_id'=>$complaint->id,'user_id'=>auth()->id(),'action'=>'complaint_created','details'=>$vendor ? 'Tiket dibuat langsung oleh VM melalui impor Excel dengan pilihan 3PL '.$vendor->name.' ('.$vendor->code.').' : 'Tiket dibuat langsung oleh VM melalui impor Excel tanpa pilihan 3PL.']);
                    app(\App\Services\ComplaintIntakeNotificationService::class)->notifyVerifiers($complaint);
                    continue;
                }
                $complaint=Complaint::query()->whereKey($row['complaint_id']??null)->lockForUpdate()->first();
                if(!$complaint||!in_array($complaint->source,['CS','VM'],true)||!in_array($complaint->status,['New','Baru','Menunggu Verifikasi'],true)||$complaint->verified_by!==null){
                    throw \Illuminate\Validation\ValidationException::withMessages(['excel'=>'Salah satu tiket sudah berubah atau tidak lagi menunggu verifikasi. Muat ulang Daftar Tiket lalu periksa kembali Excel.']);
                }
                if($complaint->missingInitialData()===[]){
                    throw \Illuminate\Validation\ValidationException::withMessages(['excel'=>'Tiket '.$complaint->ticket_no.' sudah lengkap dan dilewati tanpa perubahan.']);
                }
                $changes=[];
                foreach(($row['update_fields']??[]) as $field){
                    if($field==='recommended_vendor_id'&&filled($values[$field]??null)&&!$complaint->assignments()->exists())$changes[$field]=$values[$field];
                    elseif(in_array($field,['waybill_no','third_party_waybill','complaint_location','category','description'],true)&&blank($complaint->{$field})&&filled($values[$field]??null))$changes[$field]=$values[$field];
                }
                if(isset($changes['recommended_vendor_id']))$changes['recommended_vendor_selected_at']=now();
                if($changes===[])throw \Illuminate\Validation\ValidationException::withMessages(['excel'=>'Tidak ada kolom kosong yang dapat dilengkapi; data tiket tidak diubah.']);
                $complaint->fill($changes);
                $complaint->save();
                $complaint->histories()->create(['user_id'=>auth()->id(),'from_status'=>$complaint->status,'to_status'=>$complaint->status,'note'=>'Data dilengkapi VM melalui impor Excel.']);
                ActivityLog::create(['complaint_id'=>$complaint->id,'user_id'=>auth()->id(),'action'=>'complaint_data_updated','details'=>'Data tiket dilengkapi VM melalui impor Excel.']);
            }
        });
    }catch(\Illuminate\Validation\ValidationException $exception){
        session()->put('vm_excel_imports.'.$token,['user_id'=>auth()->id(),'rows'=>$rows]);
        return view('complaints.import-preview',[
            'rows'=>$rows,
            'token'=>$token,
            'result'=>null,
            'databaseError'=>implode(' ',\Illuminate\Support\Arr::flatten($exception->errors())),
        ]);
    }catch(\Illuminate\Database\QueryException $exception){
        report($exception);
        return view('complaints.import-preview',[
            'rows'=>$rows,
            'token'=>$token,
            'result'=>null,
            'databaseError'=>'Impor dibatalkan karena penyimpanan database gagal. Tidak ada data yang disimpan. Silakan coba kembali atau hubungi administrator.',
        ]);
    }

    session()->forget('vm_excel_imports.'.$token);
    $success=count($validRows);
    $failed=count($invalidRows);
    $errorReportToken=null;
    if($failed){
        $errorReportToken=bin2hex(random_bytes(24));
        session()->put('vm_excel_imports.'.$errorReportToken,['user_id'=>auth()->id(),'rows'=>$rows]);
    }

    $message="Import selesai: $success berhasil, $failed gagal.";
    $redirect=redirect()->route('complaints.list')->with('ok',$message);
    if($errorReportToken)$redirect->with('import_error_report_token',$errorReportToken);
    return $redirect;
 })->middleware('role:cs,vm')->name('complaints.import.confirm');
 Route::post('/complaints/import/cancel',function(){
    if(auth()->user()->role==='cs'){
        $token=request()->validate(['token'=>'required|string|size:48'])['token'];
        $preview=session()->get('cs_excel_imports.'.$token);
        abort_unless(is_array($preview)&&($preview['user_id']??null)===auth()->id(),404);
        session()->forget('cs_excel_imports.'.$token);
        return redirect()->route('complaints.create')->with('ok','Impor Excel dibatalkan. Tidak ada data yang disimpan.');
    }
    abort_unless(auth()->user()->role==='vm',403);
    $token=request()->validate(['token'=>'required|string|size:48'])['token'];
    $preview=session()->get('vm_excel_imports.'.$token);
    abort_unless(is_array($preview)&&($preview['user_id']??null)===auth()->id(),404);
    session()->forget('vm_excel_imports.'.$token);
    return redirect()->route('complaints.list')->with('ok','Impor Excel dibatalkan. Tidak ada data yang disimpan.');
 })->middleware('role:cs,vm')->name('complaints.import.cancel');
 Route::get('/complaints/export/csv',function(){
    $filters=request()->validate(['search'=>'nullable|string|max:100','status'=>'nullable|string|max:80','verification_queue'=>'nullable|in:1','format'=>'nullable|in:csv,xlsx']);
    $query=Complaint::query()->when(auth()->user()->role==='cs',fn($builder)=>$builder->where('created_by',auth()->id()));
    if(auth()->user()->role==='vm'){
        $query->whereIn('source',['CS','VM']);
        if(($filters['verification_queue']??null)==='1'){
            $query->where(function($stages){
                $stages->where(function($pending){
                    $pending->whereIn('status',['New','Baru','Menunggu Verifikasi'])->whereNull('verified_by');
                })->orWhere(function($ready){$ready->where('status','Siap Assignment')->whereNotNull('verified_by')->whereDoesntHave('assignments');});
            });
        }
    }
    if(!empty($filters['search']))$query->where(fn($builder)=>$builder->where('ticket_no','like','%'.$filters['search'].'%')->orWhere('waybill_no','like','%'.$filters['search'].'%')->orWhere('third_party_waybill','like','%'.$filters['search'].'%')->orWhere('agent_name','like','%'.$filters['search'].'%'));
    if(!empty($filters['status']))$query->where('status',$filters['status']);
    if(($filters['format']??'csv')==='xlsx'){
        $spreadsheet=new Spreadsheet();$sheet=$spreadsheet->getActiveSheet();$headers=['No. Tiket','No. Resi Wahana','No. Resi 3PL','Nama Agen','ID Agen','Kota Asal Agen','PIC','Tujuan Pengiriman','Tanggal Resi Dibuat','Kode Kantor Tujuan','Status Terakhir','Jenis Complaint','Keluhan','Input Oleh','Status','Prioritas','Nama 3PL','SLA Deadline','Tanggal Dibuat'];
        $sheet->fromArray($headers,null,'A1');$rowNumber=2;
        $query->with(['creator','vendor'])->orderBy('id')->chunkById(500,function($complaints)use($sheet,&$rowNumber){foreach($complaints as $complaint){$sheet->fromArray([$complaint->ticket_no,$complaint->waybill_no,$complaint->third_party_waybill,$complaint->agent_name,$complaint->agent_id,$complaint->agent_city,$complaint->pic,$complaint->destination,$complaint->waybill_date?->format('Y-m-d'),$complaint->office_code,$complaint->last_status,$complaint->category,$complaint->description,$complaint->creator?->name,$complaint->status,$complaint->priority,$complaint->vendor?->name,$complaint->sla_deadline?->format('Y-m-d H:i:s'),$complaint->created_at?->format('Y-m-d H:i:s')],null,'A'.$rowNumber++);}});
        $sheet->getStyle('A1:S1')->getFont()->setBold(true);$sheet->freezePane('A2');$sheet->setAutoFilter('A1:S'.max(1,$rowNumber-1));
        return response()->streamDownload(fn()=>(new Xlsx($spreadsheet))->save('php://output'),'daftar-tiket-'.now()->format('Ymd-His').'.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
    return response()->streamDownload(function()use($query){
        $output=fopen('php://output','w');
        fwrite($output,"\xEF\xBB\xBF");
        fputcsv($output,['No. Ticket','No. Resi Wahana','No. Resi 3PL','Nama Agen','ID Agen','Kota Asal Agen','PIC','Tujuan Pengiriman','Tanggal Resi Dibuat','Kode Kantor Tujuan','Status Terakhir','Jenis Complaint','Keluhan','Input Oleh','Status','Priority','Vendor','SLA Deadline','Tanggal Input'],',','"','');
        $query->with(['creator','vendor'])->orderBy('id')->chunkById(500,function($complaints)use($output){
            foreach($complaints as $complaint)fputcsv($output,[$complaint->ticket_no,$complaint->waybill_no,$complaint->third_party_waybill,$complaint->agent_name,$complaint->agent_id,$complaint->agent_city,$complaint->pic,$complaint->destination,$complaint->waybill_date?->format('Y-m-d'),$complaint->office_code,$complaint->last_status,$complaint->category,$complaint->description,$complaint->creator?->name,$complaint->status,$complaint->priority,$complaint->vendor?->name,$complaint->sla_deadline?->format('Y-m-d H:i:s'),$complaint->created_at?->format('Y-m-d H:i:s')],',','"','');
        });
        fclose($output);
    },'daftar-tiket-'.now()->format('Ymd-His').'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
 })->middleware('role:cs,vm')->name('complaints.export.csv');
Route::get('/complaints/{complaint}',function(Complaint $complaint){
    if(auth()->user()->role==='3pl'&&!wcmsCanManageComplaint($complaint,auth()->user()))abort(403);
    if(auth()->user()->role==='3pl')return redirect()->route('3pl.handling.show',$complaint);
    if(auth()->user()->role==='cs'&&!wcmsCanCsAccessComplaint($complaint,auth()->user()))abort(403);
    wcmsMarkComplaintMessagesRead($complaint,auth()->user());
    $complaint->load(['creator','picUser','histories.user','activities.user','messages.user','messages.reads','messages.recipients','followUps.creator','followUps.children.creator','revisions.user','evidences.user','vendor','reportingVendor','recommendedVendor','assignments.assigner','assignments.vendor','handlings.user','handlings.reviewer','handlings.evidences.user','roleStatusHistories.user','closure','customerSatisfaction']);
    $activityTimeline=app(\App\Services\ComplaintActivityTimeline::class)->for($complaint);
    $vendorSelectionActivity=$complaint->activities()->with('user:id,name,role')->whereIn('action',['complaint_created','complaint_data_updated'])->latest('created_at')->first();
    $vendorSelectedBy=$vendorSelectionActivity?->user;
    if(!$vendorSelectedBy || $vendorSelectedBy->role!=='cs')$vendorSelectedBy=$complaint->creator;
    $verificationVendors=auth()->user()->role==='vm'&&$complaint->source!=='3PL'&&in_array($complaint->status,['New','Baru','Menunggu Verifikasi','Siap Assignment'],true)
        ? Vendor::query()->orderBy('name')->get()
        : collect();
    return view('complaints.show',['complaint'=>$complaint,'activityTimeline'=>$activityTimeline,'vendors'=>Vendor::where('active',true)->orderBy('name')->get(),'verificationVendors'=>$verificationVendors,'slaConfigurations'=>SlaConfiguration::HOURS_BY_PRIORITY,'vendorSelectedBy'=>$vendorSelectedBy]);
 })->whereNumber('complaint')->name('complaints.show');
Route::post('/complaints/{complaint}/verify',function(Complaint $complaint,ComplaintWorkflowService $workflow){
    $data=request()->validate([
        'decision'=>'required|in:accept,reject',
        'priority'=>'required_if:decision,accept|nullable|in:Low,Medium,High,Critical',
        'category'=>'nullable|in:'.implode(',',Complaint::complaintCategoriesForRole(auth()->user()->role)),
        'vendor_id'=>'nullable|exists:vendors,id',
        'third_party_waybill'=>'nullable|string|max:100',
        'note'=>'nullable|string|max:5000',
        'rejection_reason'=>'required_if:decision,reject|nullable|string|max:5000',
    ]);
    try {
        DB::transaction(function()use($complaint,$workflow,$data){
            $locked=Complaint::query()->lockForUpdate()->findOrFail($complaint->id);
            if(!in_array($locked->source,['CS','VM'],true)||!in_array($locked->status,['New','Baru','Menunggu Verifikasi'],true)||$locked->verified_by!==null){
                throw \Illuminate\Validation\ValidationException::withMessages(['decision'=>'Tiket sudah diproses atau tidak berada pada antrean verifikasi. Muat ulang halaman.']);
            }
            if(in_array($locked->status,['New','Baru'],true)){
                $workflow->sendToVerification($locked,auth()->user());
                $locked->refresh();
            }
            if($data['decision']==='reject'){
                $workflow->reject($locked,auth()->user(),$data['rejection_reason']);
                return;
            }
            $selectedCategory=$data['category']??$locked->category;
            if(blank($selectedCategory)||$selectedCategory===Complaint::UNCLASSIFIED_CATEGORY){
                throw \Illuminate\Validation\ValidationException::withMessages(['category'=>'Pilih Jenis Keluhan sebelum tiket diverifikasi.']);
            }
            $locked->category=$selectedCategory;
            $missing=$locked->missingInitialData();
            if($missing){
                throw \Illuminate\Validation\ValidationException::withMessages(['verification'=>'Lengkapi data berikut pada Daftar Tiket: '.implode(', ',array_values($missing)).'.']);
            }
            $vendorId=$data['vendor_id'] ?? ($locked->recommended_vendor_id ?: $locked->vendor_id);
            $vendor=Vendor::query()->whereKey($vendorId)->where('active',true)->first();
            if(!$vendor){
                throw \Illuminate\Validation\ValidationException::withMessages(['vendor_id'=>'Vendor yang dipilih tidak aktif atau tidak tersedia.']);
            }
            $workflow->verify($locked,auth()->user(),true,$data['note']??'');
            $workflow->assign($locked,auth()->user(),$vendor,null,$data['note']??'',$data['third_party_waybill']??null,$data['priority']);
        });
    } catch (\Illuminate\Validation\ValidationException $exception) {
        throw $exception;
    } catch (\Throwable $exception) {
        report($exception);
        return back()->withInput()->withErrors(['decision'=>'Complaint belum dapat diproses. Tidak ada perubahan yang disimpan; silakan coba lagi.']);
    }
    if(($data['decision']??'')==='reject')return redirect()->route('complaints.list')->with('ok','Complaint dikembalikan kepada CS dengan alasan penolakan.');
    return redirect()->route('vm.monitoring')->with('ok','Complaint diterima dan berhasil di-assign ke 3PL.');
})->middleware('role:vm')->name('complaints.verify');
 Route::post('/complaints/{complaint}/revise-data',function(Complaint $complaint){
    abort_unless(auth()->user()->role==='cs'&&(int)$complaint->created_by===(int)auth()->id()&&$complaint->source==='CS'&&$complaint->status==='Perlu Revisi Data',403);
    $rules=['waybill_no'=>'required|string|max:100','description'=>'required|string|max:5000','agent_name'=>'required|max:150','agent_id'=>'required|max:100','agent_city'=>'required|string|max:150','destination'=>'required|string|max:150','waybill_date'=>'required|date|before_or_equal:today','pic'=>'required|string|max:150','last_status'=>'required|string|max:255','complaint_location'=>'nullable|string|max:255'];
    // Kota boleh berasal dari mana saja. Master kota hanya dipakai sebagai
    // autocomplete/canonicalisasi jika cocok; nama manual tetap disimpan.
    request()->merge([
        'agent_city'=>City::resolveName(request('agent_city')),
        'destination'=>City::resolveName(request('destination')),
    ]);
    $rules['agent_city']='required|string|max:150';
    $rules['destination']='required|string|max:150';
    $data=request()->validate($rules);
    $data['pic']=trim($data['pic']);
    $data['pic_user_id']=null;
    DB::transaction(function()use($complaint,$data){
        $locked=Complaint::query()->lockForUpdate()->findOrFail($complaint->id);
        abort_unless($locked->source==='CS'&&(int)$locked->created_by===(int)auth()->id()&&$locked->status==='Perlu Revisi Data',409);
        $locked->update($data+['status'=>'Menunggu Verifikasi','verified_by'=>null,'verification_note'=>null]);
        $locked->revisions()->where('type','data')->where('status','Open')->update(['status'=>'Closed']);
        $locked->histories()->create(['user_id'=>auth()->id(),'from_status'=>'Perlu Revisi Data','to_status'=>'Menunggu Verifikasi','note'=>'Data complaint diperbaiki CS dan diajukan ulang.']);
        ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>auth()->id(),'action'=>'complaint_resubmitted','details'=>'Data complaint diperbaiki CS dan diajukan ulang untuk verifikasi VM.']);
        User::where('role','vm')->each(fn($vm)=>$vm->notify(new ComplaintNotification('Complaint siap diverifikasi',$locked->ticket_no.' telah diperbaiki CS dan menunggu verifikasi.',$locked->id)));
    });
    return redirect()->route('complaints.list')->with('ok','Data revisi tersimpan dan tiket dikirim kembali ke antrean verifikasi VM.');
 })->middleware('role:cs')->name('complaints.revise-data');
 Route::post('/complaints/{complaint}/assign',function(Complaint $complaint,ComplaintWorkflowService $workflow){
    $data=request()->validate(['vendor_id'=>'nullable|integer|exists:vendors,id','priority'=>'required|in:Low,Medium,High,Critical','third_party_waybill'=>'nullable|string|max:100','instruction'=>'nullable|string|max:5000']);
    $vendorId=$data['vendor_id'] ?? ($complaint->recommended_vendor_id ?: $complaint->vendor_id);
    $vendor=Vendor::query()->whereKey($vendorId)->where('active',true)->first();
    if(!$vendor)throw \Illuminate\Validation\ValidationException::withMessages(['vendor_id'=>'Vendor tidak aktif atau tidak tersedia.']);
    $workflow->assign($complaint,auth()->user(),$vendor,null,$data['instruction']??'',$data['third_party_waybill']??null,$data['priority']);
    return redirect()->route('vm.monitoring')->with('ok','Complaint berhasil di-assign ke 3PL.');
 })->middleware('role:vm')->name('complaints.assign');
 Route::post('/vm/assign/bulk',function(ComplaintWorkflowService $workflow){
    $data=request()->validate([
        'complaint_ids'=>'required|array|min:1|max:25',
        'complaint_ids.*'=>'required|integer|distinct|exists:complaints,id',
        'vendor_id'=>'required|integer|exists:vendors,id',
        'priority'=>'required|in:Low,Medium,High,Critical',
        'instruction'=>'nullable|string|max:5000',
    ]);
    $vendor=Vendor::query()->whereKey($data['vendor_id'])->where('active',true)->first();
    if(!$vendor)throw \Illuminate\Validation\ValidationException::withMessages(['vendor_id'=>'Vendor tidak aktif atau tidak tersedia.']);
    DB::transaction(function()use($data,$workflow,$vendor){
        foreach($data['complaint_ids'] as $id){
            $complaint=Complaint::query()->lockForUpdate()->findOrFail($id);
            $thirdPartyWaybill=filled($complaint->third_party_waybill) ? trim((string)$complaint->third_party_waybill) : null;
            $ticketVendor=$complaint->recommended_vendor_id
                ? Vendor::query()->whereKey($complaint->recommended_vendor_id)->where('active',true)->first()
                : $vendor;
            if(!$ticketVendor)throw \Illuminate\Validation\ValidationException::withMessages(['vendor_id'=>'Rekomendasi 3PL tiket '.$complaint->ticket_no.' tidak aktif.']);
            $workflow->assign($complaint,auth()->user(),$ticketVendor,null,$data['instruction']??'',$thirdPartyWaybill,$data['priority']);
        }
    });
    return redirect()->route('vm.verification')->with('ok',count($data['complaint_ids']).' tiket berhasil di-assign.');
 })->middleware('role:vm')->name('complaints.assign.bulk');
 Route::post('/complaints/{complaint}/accept',function(Complaint $complaint,ComplaintWorkflowService $w){$w->accept($complaint,auth()->user());return redirect()->route('3pl.handling.show',$complaint)->with('ok','Penanganan dimulai. Progres dapat disimpan sebelum balasan dikirim ke VM.');})->middleware('role:3pl')->name('complaints.accept');
 Route::post('/3pl/complaints/{complaint}/handle', function (Complaint $complaint) {
    $user = auth()->user();
    abort_unless($user->vendor_id && (int) $complaint->vendor_id === (int) $user->vendor_id && (($complaint->source === '3PL' && (int) $complaint->created_by === (int) $user->id) || $complaint->assignments()->where('vendor_id', $user->vendor_id)->exists()), 403);
    $data = request()->validate([
        'action' => 'required|string|in:'.implode(',', \App\Models\Handling::THREEPL_HANDLING_TYPES),
        'action_other' => ['required_if:action,Lainnya', 'nullable', 'string', 'max:500'],
        'investigation' => 'nullable|string|max:5000',
        'evidence_files' => 'nullable|array|max:10',
        'evidence_files.*' => 'file|mimes:jpg,jpeg,png,gif,webp,mp4,webm,mov|max:51200',
    ]);
    $stored = [];
    try {
        DB::transaction(function () use ($complaint, $user, $data, &$stored): void {
            $locked = Complaint::query()->lockForUpdate()->findOrFail($complaint->id);
            abort_unless(wcmsCanManageComplaint($locked,$user), 403);
            if ($locked->status !== 'Dalam Penanganan' || $locked->accepted_at || !in_array($locked->threepl_status, ['Baru', 'Baru Ditugaskan', 'Tugas Diterima', 'Menunggu Penanganan', null], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['status' => 'Tiket sudah ditangani atau tidak tersedia di Keluhan Saya.']);
            }
            $now = now();
            $handling = $locked->handlings()->create([
                'user_id' => $user->id, 'vendor_id' => $locked->vendor_id,
                'version' => ((int) $locked->handlings()->max('version')) + 1,
                'action' => $data['action'], 'action_detail' => $data['action'],
                'action_other' => $data['action'] === 'Lainnya' ? trim((string) ($data['action_other'] ?? '')) : null,
                'investigation' => filled($data['investigation'] ?? null) ? trim($data['investigation']) : null,
                'input_method' => 'manual', 'status' => 'Submitted', 'submitted_at' => $now,
            ]);
            foreach (request()->file('evidence_files', []) as $file) {
                $path = $file->store('evidence', 'public'); $stored[] = $path;
                Evidence::create(['complaint_id' => $locked->id, 'handling_id' => $handling->id, 'user_id' => $user->id, 'title' => $file->getClientOriginalName(), 'path' => $path]);
            }
            $locked->update(['accepted_at' => $now, 'accepted_by' => $user->id, 'submitted_at' => $now, 'submitted_by' => $user->id, 'handling_action' => $data['action'], 'handling_result' => $data['investigation'] ?? null]);
            $locked->setRoleStatus('3pl', 'Sedang Ditangani', $user);
            $locked->setRoleStatus('vm', 'Dalam Penanganan', $user);
            $locked->setRoleStatus('cs', 'Dalam Penanganan', $user);
            ActivityLog::create(['complaint_id' => $locked->id, 'user_id' => $user->id, 'action' => 'threepl_handling_started', 'details' => 'Penanganan pertama: '.$data['action']]);
        });
    } catch (\Throwable $exception) {
        if ($stored) Storage::disk('public')->delete($stored);
        throw $exception;
    }
    return redirect()->route('3pl.monitoring')->with('ok', 'Penanganan tersimpan. Tiket berpindah ke Monitoring Keluhan.');
 })->whereNumber('complaint')->middleware('role:3pl')->name('3pl.handling.start');
 Route::post('/complaints/{complaint}/threepl-progress',function(Complaint $complaint){abort_unless(wcmsCanManageComplaint($complaint,auth()->user()),403);return redirect()->route('3pl.handling.show',$complaint)->with('ok','Simpan progres penanganan pada formulir tiket agar status dan monitoring diperbarui.');})->middleware('role:3pl')->name('complaints.threepl-progress');
 Route::post('/complaints/{complaint}/evidence',function(Complaint $complaint){abort_unless(wcmsCanManageComplaint($complaint,auth()->user())&&in_array($complaint->status,['Dalam Penanganan','Perlu Revisi','Revisi Penanganan'],true),403);$d=request()->validate(['title'=>'required|max:200','description'=>'nullable|max:2000','file'=>'nullable|file|mimes:jpg,jpeg,png,gif,webp,mp4,webm,mov,pdf,doc,docx|max:51200','url'=>'nullable|url:http,https|max:2048','method'=>'required|in:file,link']);if($d['method']==='file'&&!request()->hasFile('file'))throw \Illuminate\Validation\ValidationException::withMessages(['file'=>'Pilih file bukti.']);if($d['method']==='link'&&!filled($d['url']??null))throw \Illuminate\Validation\ValidationException::withMessages(['url'=>'Masukkan link bukti.']);$assignment=$complaint->assignments()->where('vendor_id',auth()->user()->vendor_id)->orderByDesc('assigned_at')->orderByDesc('id')->firstOrFail();$path=request()->hasFile('file')?request()->file('file')->store('evidence','public'):null;$evidence=Evidence::create(['complaint_id'=>$complaint->id,'assignment_id'=>$assignment->id,'user_id'=>auth()->id(),'title'=>$d['title'],'description'=>$d['description']??null,'path'=>$path,'url'=>$d['method']==='link'?$d['url']:null]);wcmsRecordEvidenceUpload($evidence);return back()->with('ok','Bukti tersimpan.');})->middleware('role:3pl')->name('complaints.evidence');
 Route::get('/evidence/{evidence}/preview',function(Evidence $evidence){
    $complaint=Complaint::findOrFail($evidence->complaint_id);
    if(auth()->user()->role==='3pl'&&!wcmsCanManageComplaint($complaint,auth()->user()))abort(403);
    if(auth()->user()->role==='3pl'&&$evidence->assignment_id&&!$evidence->assignment()->where('vendor_id',auth()->user()->vendor_id)->exists())abort(403);
    if(auth()->user()->role==='cs'&&!wcmsCanCsAccessComplaint($complaint,auth()->user()))abort(403);
    if($evidence->url){$scheme=strtolower((string)parse_url($evidence->url,PHP_URL_SCHEME));abort_unless(in_array($scheme,['http','https'],true),404);return redirect()->away($evidence->url);}
    abort_unless($evidence->path&&Storage::disk('public')->exists($evidence->path),404);
    return response()->file(Storage::disk('public')->path($evidence->path),[
        'Content-Type'=>Storage::disk('public')->mimeType($evidence->path) ?: 'application/octet-stream',
        'X-Content-Type-Options'=>'nosniff',
        'Content-Disposition'=>'inline; filename="'.str_replace('"','',basename($evidence->path)).'"',
    ]);
 })->name('evidence.preview');
 Route::get('/evidence/{evidence}',function(Evidence $evidence){$c=Complaint::findOrFail($evidence->complaint_id);if(auth()->user()->role==='3pl'&&!wcmsCanManageComplaint($c,auth()->user()))abort(403);if(auth()->user()->role==='3pl'&&$evidence->assignment_id&&!$evidence->assignment()->where('vendor_id',auth()->user()->vendor_id)->exists())abort(403);if(auth()->user()->role==='cs'&&!wcmsCanCsAccessComplaint($c,auth()->user()))abort(403);if($evidence->url){$scheme=strtolower((string)parse_url($evidence->url,PHP_URL_SCHEME));abort_unless(in_array($scheme,['http','https'],true),404);return redirect()->away($evidence->url);}abort_unless($evidence->path,404);return Storage::disk('public')->download($evidence->path);})->name('evidence.download');
 Route::post('/complaints/{complaint}/handling',function(Complaint $complaint,ComplaintWorkflowService $w){$data=request()->validate(['action_detail'=>'required|string|max:5000','investigation'=>'required|string|max:5000','action'=>'required|in:'.implode(',',\App\Models\Handling::actionOptions()),'action_other'=>'required_if:action,Lainnya|nullable|string|max:500','checklist'=>'nullable|array','obstacle'=>'nullable|string|max:5000']);$data['legacy_review_flow']=true;$w->submit($complaint,auth()->user(),$data);return back()->with('ok','Balasan terkirim ke VM dengan status Menunggu Review.');})->middleware('role:3pl')->name('complaints.handling');
 Route::post('/complaints/{complaint}/review',function(Complaint $complaint,ComplaintWorkflowService $w){$d=request()->validate(['decision'=>'required|in:close,revise,followup,csinfo','note'=>'nullable|required_if:decision,close,revise,followup,csinfo|string|max:5000','reopen_reason'=>'nullable|string|max:5000']);if($complaint->source==='3PL'&&in_array($complaint->status,['New','Reopen'],true)){$map=['followup'=>'followup_3pl','csinfo'=>'followup_cs','close'=>'close'];$w->directThreeplAction($complaint,auth()->user(),$map[$d['decision']]??$d['decision'],$d['note']??'');}else{$w->review($complaint,auth()->user(),$d['decision'],$d['note']??'',$d['decision']==='followup');}if(in_array($d['decision'],['followup','csinfo'],true)&&$complaint->source!=='3PL'){$title=$d['decision']==='csinfo'?'Konfirmasi diperlukan dari VM':'Follow-up customer diperlukan';$message=$complaint->ticket_no.': '.$d['note'];$pic=$complaint->picUser()->where('role','cs')->where('active',true)->first();if($pic)$pic->notify(new ComplaintNotification($title,$message,$complaint->id,'customer_followup_requested','review-'.$complaint->id.'-'.$d['decision'].'-'.$pic->id));elseif($complaint->source==='VM')User::where('role','cs')->where('active',true)->each(fn($cs)=>$cs->notify(new ComplaintNotification($title,$message,$complaint->id,'customer_followup_requested','review-'.$complaint->id.'-'.$d['decision'].'-'.$cs->id)));else $complaint->creator()->firstOrFail()->notify(new ComplaintNotification($title,$message,$complaint->id,'customer_followup_requested','review-'.$complaint->id.'-'.$d['decision'].'-'.$complaint->created_by));}return redirect()->route('vm.monitoring',request()->only(['search','category','vendor_id','priority','input_by','sla_status','status','period','from','to','page']))->with('ok',match($d['decision']){'close'=>'Complaint disetujui dan ditutup.','revise'=>'Complaint dikembalikan ke 3PL untuk direvisi.','followup'=>'Complaint dikirim ke 3PL untuk ditindaklanjuti.','csinfo'=>'Complaint dikirim ke CS untuk follow-up.'});})->middleware('role:vm')->name('complaints.review');
 Route::put('/complaints/{complaint}/vm-note',function(Complaint $complaint){
    abort_unless(auth()->user()->role==='vm'&&$complaint->assignments()->exists(),403);
    $data=request()->validate(['review_note'=>'nullable|string|max:5000']);
    DB::transaction(function()use($complaint,$data){
        $locked=Complaint::query()->lockForUpdate()->findOrFail($complaint->id);
        $locked->update(['review_note'=>$data['review_note']??null]);
        ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>auth()->id(),'action'=>'vm_note_saved','details'=>filled($data['review_note']??null)?'Catatan VM diperbarui.':'Catatan VM dihapus.']);
    });
    return back()->with('ok','Catatan VM berhasil disimpan.');
 })->middleware('role:vm')->name('complaints.vm-note');
 Route::post('/complaints/{complaint}/vm-update',function(Complaint $complaint){
    abort_unless(auth()->user()->role==='vm' && $complaint->source==='3PL' && in_array($complaint->status,['New','Reopen','Dalam Penanganan','Perlu Revisi','Revisi Penanganan'],true),403);
    $data=request()->validate([
        'action'=>'required|string|max:150',
        'progress_status'=>'required|string|max:150',
        'progress_note'=>'required|string|max:5000',
        'evidence_file'=>'nullable|file|mimes:jpg,jpeg,png,gif,webp,mp4,webm,mov,pdf|max:51200',
        'evidence_url'=>'nullable|url:http,https|max:2048',
    ]);
    abort_if(request()->hasFile('evidence_file') && filled($data['evidence_url']??null),422,'Pilih satu jenis bukti: file atau link.');
    DB::transaction(function()use($complaint,$data){
        $locked=Complaint::query()->lockForUpdate()->findOrFail($complaint->id);
        abort_unless($locked->source==='3PL' && in_array($locked->status,['New','Reopen','Dalam Penanganan','Perlu Revisi','Revisi Penanganan'],true),409,'Tiket tidak dapat diperbarui pada status saat ini.');
        $version=(int)$locked->handlings()->max('version')+1;
        $handling=$locked->handlings()->create([
            'user_id'=>auth()->id(), 'version'=>$version, 'action'=>$data['action'],
            'action_detail'=>$data['action'], 'investigation'=>$data['progress_note'],
            'progress_status'=>$data['progress_status'], 'progress_note'=>$data['progress_note'],
            'status'=>'Update', 'submitted_at'=>now(),
        ]);
        $fromStatus=$locked->status;
        $locked->update(['status'=>'Dalam Penanganan','threepl_status'=>'Sedang Ditangani']);
        $locked->histories()->create(['user_id'=>auth()->id(),'from_status'=>$fromStatus,'to_status'=>'Dalam Penanganan','note'=>'Update penanganan VM: '.$data['progress_note']]);
        ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>auth()->id(),'action'=>'vm_handling_update_saved','details'=>'VM menyimpan update penanganan pada tiket input 3PL.']);
        if(request()->hasFile('evidence_file') || filled($data['evidence_url']??null)){
            $evidence=Evidence::create(['complaint_id'=>$locked->id,'handling_id'=>$handling->id,'user_id'=>auth()->id(),'title'=>'Bukti update VM','path'=>request()->file('evidence_file')?->store('evidence/'.$locked->id,'public'),'url'=>$data['evidence_url']??null]);
            wcmsRecordEvidenceUpload($evidence);
        }
        $recipients=User::query()->where('active',true)->where(function($users)use($locked){$users->where('role','cs')->orWhere(fn($threepl)=>$threepl->where('role','3pl')->where('vendor_id',$locked->vendor_id));})->get();
        $message=$locked->messages()->create(['user_id'=>auth()->id(),'body'=>'Update penanganan VM: '.trim($data['progress_note']),'internal'=>false,'recipient_role'=>null]);
        $now=now();
        if($recipients->isNotEmpty())DB::table('complaint_message_recipients')->insertOrIgnore($recipients->reject(fn($recipient)=>(int)$recipient->id===(int)auth()->id())->map(fn($recipient)=>['message_id'=>$message->id,'user_id'=>$recipient->id,'read_at'=>null,'created_at'=>$now,'updated_at'=>$now])->values()->all());
    });
    return redirect()->route('complaints.show',$complaint)->with('ok','Update penanganan VM tersimpan dan dibagikan kepada CS serta 3PL.');
 })->middleware('role:vm')->name('complaints.vm-update');
 Route::post('/complaints/{complaint}/push-3pl',function(Complaint $complaint){
    abort_unless(auth()->user()->role==='vm'&&$complaint->vendor_id&&($complaint->source==='3PL'||$complaint->assignments()->exists())&&$complaint->status!=='Closed',403);
    $data=request()->validate(['instruction'=>'required|string|max:5000']);
    DB::transaction(function()use($complaint,$data){
        $locked=Complaint::query()->lockForUpdate()->findOrFail($complaint->id);
        abort_unless(!in_array($locked->status,['Closed','Rejected'],true),409,'Tiket sudah tidak menerima instruksi baru.');
        $locked->messages()->create(['user_id'=>auth()->id(),'body'=>trim($data['instruction']),'internal'=>false,'recipient_role'=>'3pl']);
        if($locked->status==='Reopen'){
            $fromStatus=$locked->status;
            $locked->update(['status'=>'Dalam Penanganan']);
            $locked->histories()->create(['user_id'=>auth()->id(),'from_status'=>$fromStatus,'to_status'=>'Dalam Penanganan','note'=>'Instruksi Follow Up 3PL dikirim setelah Reopen.']);
            $locked->setRoleStatus('vm','Menunggu Penanganan',auth()->user(),trim($data['instruction']));
            $locked->setRoleStatus('3pl','Baru',auth()->user(),trim($data['instruction']));
            $locked->setRoleStatus('cs','Dalam Penanganan',auth()->user(),trim($data['instruction']));
        }
        ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>auth()->id(),'action'=>'vm_push_3pl','details'=>'Push ke 3PL: '.trim($data['instruction'])]);
        User::query()->where('role','3pl')->where('vendor_id',$locked->vendor_id)->where('active',true)->get()->each(fn(User $user)=>$user->notify(new ComplaintNotification('Instruksi baru dari VM',$locked->ticket_no.': '.trim($data['instruction']),$locked->id,'vm_push_3pl')));
    });
    return back()->with('ok','Instruksi berhasil dikirim ke 3PL dan masuk riwayat aktivitas.');
 })->middleware('role:vm')->name('complaints.push-3pl');
 Route::post('/complaints/{complaint}/follow-up/request',function(Complaint $complaint,ComplaintWorkflowService $workflow){
    abort_unless(auth()->user()->role==='vm',403);
    $data=request()->validate(['note'=>'required|string|max:5000']);
    if($complaint->source==='3PL'){
        abort_unless(ComplaintReport::isCsIssue($complaint->threeplDetails?->issue_type),422,'Jenis kendala ini tidak memiliki tujuan Follow Up Customer CS.');
        $workflow->directThreeplAction($complaint,auth()->user(),'followup_cs',$data['note']);
    }else{
        $workflow->review($complaint,auth()->user(),'followup',$data['note'],true);
    }
    $pic=$complaint->picUser()->where('role','cs')->where('active',true)->first();
    if($pic)$pic->notify(new ComplaintNotification('Follow-up customer diperlukan',$complaint->ticket_no.': '.$data['note'],$complaint->id,'customer_followup_requested','followup-request-'.$complaint->id.'-'.$pic->id));
    elseif($complaint->source==='VM')User::where('role','cs')->where('active',true)->each(fn($cs)=>$cs->notify(new ComplaintNotification('Follow-up customer diperlukan',$complaint->ticket_no.': '.$data['note'],$complaint->id,'customer_followup_requested','followup-request-'.$complaint->id.'-'.$cs->id)));
    elseif($complaint->source!=='3PL')$complaint->creator()->firstOrFail()->notify(new ComplaintNotification('Follow-up customer diperlukan',$complaint->ticket_no.': '.$data['note'],$complaint->id));
    return back()->with('ok','Follow-up diminta kepada CS dan tercatat pada riwayat tiket.');
 })->name('complaints.followup.request');
 Route::post('/complaints/{complaint}/cs-information',function(Complaint $complaint,ComplaintWorkflowService $workflow){
    $user=auth()->user();
    abort_unless($user->role==='cs'&&((int)$complaint->created_by===(int)$user->id||$complaint->source==='VM'),403);
    $data=request()->validate(['response'=>'required|string|max:5000']);
    DB::transaction(function()use($complaint,$user,$data,$workflow){
        $locked=Complaint::query()->lockForUpdate()->findOrFail($complaint->id);
        abort_unless($locked->status==='Menunggu Informasi CS',409,'Tiket tidak sedang menunggu informasi CS.');
        $message=$locked->messages()->create(['user_id'=>$user->id,'body'=>'Konfirmasi CS: '.$data['response'],'internal'=>false,'recipient_role'=>'vm']);
        $vmRecipients=User::query()->where('role','vm')->where('active',true)->get(['id']);
        $now=now();
        if($vmRecipients->isNotEmpty())DB::table('complaint_message_recipients')->insertOrIgnore($vmRecipients->map(fn($recipient)=>['message_id'=>$message->id,'user_id'=>$recipient->id,'read_at'=>null,'created_at'=>$now,'updated_at'=>$now])->all());
        ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$user->id,'action'=>'cs_confirmation_provided','details'=>'Konfirmasi akhir diterima sebelum auto close: '.$data['response']]);
        $workflow->closeByCsConfirmation($locked,$user,$data['response']);
    });
    return back()->with('ok','Konfirmasi akhir CS tersimpan dan tiket utama otomatis ditutup.');
 })->middleware('role:cs')->name('complaints.cs-information');
 Route::post('/complaints/{complaint}/follow-up',function(Complaint $complaint){
     $user = auth()->user();
     $canSubmitFollowUp = $user
         && $user->role === 'cs'
         && $complaint->status === 'Menunggu Follow-up Customer'
         && (
             (int) $complaint->created_by === (int) $user->id
             || wcmsCanCsAccessComplaint($complaint, $user)
             || $complaint->source === 'VM'
         );
     abort_unless($canSubmitFollowUp, 403);
    $data=request()->validate(['result'=>'required|string|max:5000','evidence_file'=>'nullable|file|mimes:jpg,jpeg,png,webp,pdf,doc,docx|max:10240','stage'=>'nullable|in:waiting,completed','method'=>'nullable|in:Telepon,WhatsApp,Email']);
    // The compact form completes in one save. Keep the old two-step POST contract
    // compatible for existing integrations and previously opened forms.
    $completed=!filled($data['stage']??null)||$data['stage']==='completed';
    $followUpId=null;
    DB::transaction(function()use($complaint,$data,&$completed,&$followUpId){
        $locked=Complaint::query()->lockForUpdate()->findOrFail($complaint->id);
        abort_unless($locked->status==='Menunggu Follow-up Customer',403,'Tiket tidak menunggu follow-up customer.');
        $followUp=FollowUp::create(['complaint_id'=>$locked->id,'created_by'=>auth()->id(),'method'=>'Follow Up CS','contacted_at'=>now(),'result'=>$data['result'],'status'=>$completed?'Completed':'Waiting','follow_up_source'=>'VM']);
        $followUpId=$followUp->id;
        if(request()->hasFile('evidence_file')) Evidence::create(['complaint_id'=>$locked->id,'user_id'=>auth()->id(),'title'=>'Bukti follow-up VM','path'=>request()->file('evidence_file')->store('evidence/'.$locked->id,'public')]);
        $fromStatus=$locked->status;
        $nextStatus=$completed?'Siap Ditutup':$fromStatus;
        $locked->update(['follow_up_result'=>$data['result'],'status'=>$nextStatus]);
        $locked->histories()->create(['user_id'=>auth()->id(),'from_status'=>$fromStatus,'to_status'=>$nextStatus,'note'=>($completed?'Follow-up customer selesai: ':'Customer dihubungi, menunggu jawaban: ').$data['result']]);
        if($completed){
            $locked->setRoleStatus('cs','Selesai',auth()->user());
            $locked->setRoleStatus('vm','Siap Ditutup',auth()->user());
        }else{
            $locked->setRoleStatus('cs','Menunggu Jawaban Pelanggan',auth()->user());
        }
        ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>auth()->id(),'action'=>$completed?'customer_follow_up_completed':'customer_follow_up_waiting','details'=>'Follow Up CS: '.$data['result']]);
    });
    if($completed)app(\App\Services\ComplaintWorkflowService::class)->notifyCustomerFollowupCompleted($complaint,$data['result']);
    return back()->with('ok',$completed?'Follow-up tersimpan dan diteruskan ke Final Close VM.':'Kontak customer tersimpan. Tiket menunggu jawaban customer.');
 })->name('complaints.followup');
 Route::post('/complaints/{complaint}/satisfaction',function(Complaint $complaint){
    abort_unless(auth()->user()->role==='cs'&&(int)$complaint->created_by===(int)auth()->id(),403);
    $data=request()->validate(['rating'=>'required|integer|min:1|max:5','comment'=>'nullable|string|max:1000']);
    DB::transaction(function()use($complaint,$data){
        $locked=Complaint::query()->lockForUpdate()->findOrFail($complaint->id);
        abort_unless($locked->status==='Closed',409,'Penilaian hanya dapat dicatat setelah complaint ditutup.');
        CustomerSatisfactionSurvey::updateOrCreate(
            ['complaint_id'=>$locked->id],
            ['recorded_by'=>auth()->id(),'rating'=>(int)$data['rating'],'comment'=>$data['comment']??null],
        );
        ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>auth()->id(),'action'=>'customer_satisfaction_recorded','details'=>'Penilaian customer dicatat: '.$data['rating'].'/5.']);
    });
    return back()->with('ok','Penilaian customer berhasil disimpan.');
 })->middleware('role:cs')->name('complaints.satisfaction');
 Route::post('/complaints/{complaint}/close',function(Complaint $complaint,ComplaintWorkflowService $w){$d=request()->validate(['evaluation'=>'nullable|string|max:5000','closing_note'=>'required|string|max:5000']);$evaluation=filled($d['evaluation']??null)?$d['evaluation']:$d['closing_note'];$w->close($complaint,auth()->user(),$evaluation,$d['closing_note']);return redirect()->route('vm.monitoring')->with('ok','Complaint berhasil di-Final Close dan dipindahkan ke Riwayat Complaint.');})->middleware('role:vm')->name('complaints.close');
 Route::post('/complaints/{complaint}/reopen',function(Complaint $complaint,ComplaintWorkflowService $workflow){$data=request()->validate(['reason'=>'required|string|max:5000','reopen_category'=>'nullable|in:Fake POD,Fake Return']);$workflow->reopen($complaint,auth()->user(),$data['reason'],$data['reopen_category']??null);return redirect()->route('complaints.list')->with('ok','Complaint dibuka kembali dan dikembalikan ke Daftar Keluhan.');})->middleware('role:vm')->name('complaints.reopen');
 Route::post('/complaints/{complaint}/message',function(Complaint $complaint){
    $user=auth()->user();
    $d=request()->validate(['body'=>'required|string|max:5000','recipient_role'=>'nullable|in:cs,vm,3pl','attachment'=>'nullable|file|mimes:jpg,jpeg,png,gif,webp,mp4,webm,mov,pdf|max:51200']);
    $recipientRole=$user->role==='vm'?($d['recipient_role']??'3pl'):'vm';
    abort_unless($recipientRole==='vm'||$user->role==='vm',422,'Penerima tidak sesuai dengan hak akses Anda.');
    DB::transaction(function()use($complaint,$user,$d,$recipientRole){
        $locked=Complaint::query()->lockForUpdate()->findOrFail($complaint->id);
        abort_unless(!in_array($locked->status,['Closed','Rejected'],true),409,'Tiket sudah tidak menerima update.');
        if($user->role==='cs')abort_unless(wcmsCanCsAccessComplaint($locked,$user),403);
        elseif($user->role==='3pl')abort_unless($user->vendor_id!==null&&(int)$locked->vendor_id===(int)$user->vendor_id&&$locked->assignments()->where('vendor_id',$user->vendor_id)->exists(),403);
        elseif($user->role==='vm')abort_unless($locked->assignments()->exists(),403,'Update VM hanya tersedia untuk tiket yang sudah di-assign.');
        else abort(403);
        if($recipientRole==='3pl')abort_unless($locked->vendor_id!==null&&$locked->assignments()->where('vendor_id',$locked->vendor_id)->exists(),422,'Tiket belum memiliki 3PL yang bertanggung jawab.');
        if($recipientRole==='cs')abort_unless($locked->creator?->role==='cs'||$locked->picUser?->role==='cs',422,'Tidak ada CS atau PIC yang terhubung ke tiket ini.');
        $message=Message::create(['complaint_id'=>$locked->id,'user_id'=>$user->id,'body'=>trim($d['body']),'internal'=>false,'recipient_role'=>$recipientRole]);
        if(request()->hasFile('attachment')){
            $file=request()->file('attachment');
            Evidence::create(['complaint_id'=>$locked->id,'user_id'=>$user->id,'title'=>mb_substr(basename($file->getClientOriginalName()),0,200),'description'=>'Lampiran update '.strtoupper($user->role).' kepada '.strtoupper($recipientRole),'path'=>$file->store('evidence/'.$locked->id,'public')]);
            ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$user->id,'action'=>'evidence_uploaded','details'=>'Lampiran update ditambahkan pada riwayat tiket.']);
        }
        $locked->touch();
        ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$user->id,'action'=>'message_added','details'=>'Pembaruan '.$message->id.' dikirim oleh '.strtoupper($user->role).' kepada '.strtoupper($recipientRole).'.']);
        $recipients=collect();
        if($recipientRole==='3pl')User::query()->where('role','3pl')->where('vendor_id',$locked->vendor_id)->where('active',true)->get()->each(fn($recipient)=>$recipients->push($recipient));
        elseif($recipientRole==='cs'){
            if($locked->creator?->role==='cs'&&$locked->creator->active)$recipients->push($locked->creator);
            if($locked->picUser?->role==='cs'&&$locked->picUser->active)$recipients->push($locked->picUser);
            if($recipients->isEmpty())throw \Illuminate\Validation\ValidationException::withMessages(['recipient_role'=>'Tidak ada CS atau PIC aktif yang terhubung ke tiket ini.']);
        }elseif($recipientRole==='vm')User::query()->where('role','vm')->where('active',true)->get()->each(fn($recipient)=>$recipients->push($recipient));
        else User::query()->where('role','vm')->where('active',true)->get()->each(fn($recipient)=>$recipients->push($recipient));
        $recipients=$recipients->unique('id')->reject(fn($recipient)=>(int)$recipient->id===(int)$user->id)->values();
        abort_if($recipients->isEmpty(),422,'Tidak ditemukan penerima aktif untuk update ini.');
        $now=now();
        if($recipients->isNotEmpty())DB::table('complaint_message_recipients')->insertOrIgnore($recipients->map(fn($recipient)=>['message_id'=>$message->id,'user_id'=>$recipient->id,'read_at'=>null,'created_at'=>$now,'updated_at'=>$now])->all());
        $recipients->each(fn($recipient)=>$recipient->notify(new ComplaintNotification('Pesan baru · '.$locked->ticket_no,strtoupper($user->role).' mengirim pesan pada tiket '.$locked->ticket_no.'.',$locked->id)));
    });
    return back()->with('ok','Update berhasil ditambahkan ke Riwayat Penanganan.');
 })->middleware('role:cs,vm')->name('complaints.message');
 Route::get('/notifications',fn()=>view('notifications.index',['notifications'=>auth()->user()->notifications()->latest()->paginate(20)]))->name('notifications.index');
 Route::get('/notifications/live',function(){
    $user=auth()->user();
    return response()->json([
        'unread_count'=>$user->unreadNotifications()->count(),
        'task_counts'=>wcmsSidebarTaskCounts($user),
        'notifications'=>$user->notifications()->latest()->limit(5)->get()->map(fn($item)=>[
            'id'=>$item->id,
            'title'=>$item->data['title']??'Pembaruan tiket',
            'message'=>$item->data['message']??'Terdapat pembaruan pada sistem WCMS.',
            'icon'=>match($item->data['event']??''){ 'customer_followup_requested','customer_followup_assigned_to_cs' => 'bi-person-lines-fill', 'threepl_handling_update','vm_push_3pl' => 'bi-truck', 'complaint_report_submitted' => 'bi-chat-left-text-fill', default => 'bi-bell-fill' },
            'url'=>route('notifications.open',$item->id),
            'delete_url'=>route('notifications.destroy',$item->id),
            'read_at'=>$item->read_at?->toIso8601String(),
            'created_at'=>$item->created_at?->toIso8601String(),
            'created_label'=>$item->created_at?->translatedFormat('d M Y, H:i'),
        ])->values(),
    ])->header('Cache-Control','no-store, private');
 })->name('notifications.live');
 Route::get('/notifications/{notification}',function(string $notification){
    $user=auth()->user();
    $item=$user->notifications()->findOrFail($notification);
    $complaintId=$item->data['complaint_id']??null;
    if(!$complaintId){$item->markAsRead();return redirect()->route('dashboard');}
    $complaint=Complaint::find($complaintId);
    if(!$complaint){$item->markAsRead();return redirect()->route('notifications.index')->with('ok','Tiket pada notifikasi sudah tidak tersedia.');}
    if($user->role==='cs'&&!wcmsCanCsAccessComplaint($complaint,$user))abort(403);
    if($user->role==='3pl'&&!wcmsCanManageComplaint($complaint,$user))abort(403);
    $item->markAsRead();
    return redirect()->route('complaints.show',$complaint);
 })->name('notifications.open');
 Route::post('/notifications/read-all',function(){
    auth()->user()->unreadNotifications()->update(['read_at'=>now()]);
    return back()->with('ok','Semua notifikasi telah ditandai sudah dibaca.');
 })->name('notifications.read-all');
 Route::delete('/notifications',function(){
    $deleted=auth()->user()->notifications()->delete();
    if(request()->expectsJson()) return response()->json(['deleted'=>$deleted,'unread_count'=>0]);
    return back()->with('ok','Semua notifikasi berhasil dihapus.');
 })->name('notifications.destroy-all');
 Route::delete('/notifications/{notification}',function(string $notification){
    $item=auth()->user()->notifications()->whereKey($notification)->firstOrFail();
    $item->delete();
    $unreadCount=auth()->user()->unreadNotifications()->count();
    if(request()->expectsJson()) return response()->json(['deleted'=>true,'id'=>$notification,'unread_count'=>$unreadCount]);
    return back()->with('ok','Notifikasi berhasil dihapus.');
 })->name('notifications.destroy');
 Route::get('/admin/vendors',function(){
    $filters=request()->validate(['search'=>'nullable|string|max:150','per_page'=>'nullable|in:10,25,50,100']);
    $perPage=(int)($filters['per_page']??10);
    $search=trim((string)($filters['search']??''));
    $vendors=Vendor::with('users')->when($search!=='',fn($query)=>$query->where(fn($builder)=>$builder->where('name','like','%'.$search.'%')->orWhere('code','like','%'.$search.'%')))->orderBy('name')->paginate($perPage)->withQueryString();
    return view('admin.vendors',['vendors'=>$vendors,'totalVendors'=>Vendor::count(),'activeVendors'=>Vendor::where('active',true)->count(),'linkedAccounts'=>User::query()->where('role','3pl')->whereIn('vendor_id',Vendor::query()->select('id'))->count()]);
})->middleware('role:vm')->name('vendors.index');Route::post('/admin/vendors',function(){$d=request()->validate(['name'=>'required|max:150','code'=>'required|max:50|unique:vendors,code','logo'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:2048']);if(request()->hasFile('logo'))$d['logo_path']=request()->file('logo')->store('vendors','public');unset($d['logo']);Vendor::create($d);return back()->with('ok','Master 3PL berhasil ditambahkan. Akun dibuat melalui menu Kelola Pengguna.');})->middleware('role:vm')->name('vendors.store');Route::patch('/admin/vendors/{vendor}',function(Vendor $vendor){$d=request()->validate(['name'=>'required|max:150','code'=>'required|max:50|unique:vendors,code,'.$vendor->id,'logo'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:2048']);if(request()->hasFile('logo'))$d['logo_path']=request()->file('logo')->store('vendors','public');unset($d['logo']);$vendor->update($d);$vendor->users()->where('role','3pl')->update(['name'=>'3PL '.$d['name']]);return back()->with('ok','Master 3PL berhasil diperbarui.');})->middleware('role:vm')->name('vendors.update');Route::patch('/admin/vendors/{vendor}/toggle',function(Vendor $vendor){$vendor->update(['active'=>!$vendor->active]);return back()->with('ok','Status vendor berhasil diubah.');})->middleware('role:vm')->name('vendors.toggle');Route::delete('/admin/vendors/{vendor}',function(Vendor $vendor){if($vendor->users()->exists()||$vendor->complaints()->exists()||$vendor->recommendedComplaints()->exists())return back()->withErrors(['vendor'=>'Vendor sudah digunakan sebagai akun, assignment, atau rekomendasi tiket dan tidak dapat dihapus. Nonaktifkan vendor saja.']);$vendor->delete();return back()->with('ok','Master 3PL berhasil dihapus.');})->middleware('role:vm')->name('vendors.destroy');
 Route::get('/admin/users',fn()=>view('admin.users',['users'=>User::with('vendor')->paginate(20),'vendors'=>Vendor::where('active',true)->get()]))->middleware('role:vm')->name('users.index');Route::post('/admin/users',function(){ $d=request()->validate(['name'=>'required|max:150','email'=>'required|email|unique:users','password'=>'required|min:8','role'=>'required|in:cs,vm,3pl','vendor_id'=>'nullable|required_if:role,3pl|exists:vendors,id,active,1']);if($d['role']!=='3pl')$d['vendor_id']=null;User::create($d);return back()->with('ok','Akun dibuat.');})->middleware('role:vm')->name('users.store');Route::patch('/admin/users/{user}',function(User $user){$d=request()->validate(['name'=>'required|max:150','email'=>'required|email|unique:users,email,'.$user->id,'role'=>'required|in:cs,vm,3pl','vendor_id'=>'nullable|required_if:role,3pl|exists:vendors,id,active,1','password'=>'nullable|min:8']);if($d['role']!=='3pl')$d['vendor_id']=null;if(empty($d['password']))unset($d['password']);$user->update($d);return back()->with('ok','Akun diperbarui.');})->middleware('role:vm')->name('users.update');Route::patch('/admin/users/{user}/toggle',function(User $user){$user->update(['active'=>!$user->active]);return back()->with('ok','Status akun diubah.');})->middleware('role:vm')->name('users.toggle');Route::delete('/admin/users/{user}',function(User $user){abort_if($user->id===auth()->id(),422,'Akun yang sedang digunakan tidak dapat dihapus.');$user->delete();return back()->with('ok','Akun dihapus.');})->middleware('role:vm')->name('users.destroy');
 Route::get('/complaints/list',function(){
    $isVm=auth()->user()->role==='vm';
    $filters=$isVm?request()->validate([
        'search'=>'nullable|string|max:100',
        'status'=>'nullable|in:New,Baru,Menunggu Verifikasi,Siap Assignment,Reopen',
        'vendor_id'=>'nullable|integer|exists:vendors,id',
        'reporting_vendor_id'=>'nullable|integer|exists:vendors,id',
         'input_by'=>'nullable|in:cs,vm,3pl',
        'per_page'=>'nullable|integer|in:10,25,50,100',
        'period'=>'nullable|in:7,30',
        'from'=>'nullable|date',
        'to'=>'nullable|date|after_or_equal:from',
        'threepl_search'=>'nullable|string|max:100',
        'threepl_status'=>'nullable|string|max:80',
        'threepl_vendor_id'=>'nullable|integer|exists:vendors,id',
        'threepl_from'=>'nullable|date',
        'threepl_to'=>'nullable|date|after_or_equal:threepl_from',
        'threepl_page'=>'nullable|integer|min:1',
    ]):request()->validate(['per_page'=>'nullable|integer|in:10,25,50,100']);
    $perPage=(int)($filters['per_page']??10);
     $q=Complaint::with(['vendor','reportingVendor','recommendedVendor','creator','evidences','assignments']);
    if($isVm){
        $q->where(function($sourceQueue){
            $sourceQueue->where(function($standard){
                // Antrean Daftar Keluhan hanya untuk tiket CS. Tiket VM
                // diverifikasi dari halaman input/detail lalu masuk monitoring.
                $standard->where('source','CS')
                    ->where(function($queue){
                            $queue->where(function($pending){$pending->whereIn('status',['New','Baru','Menunggu Verifikasi','Reopen'])->whereNull('verified_by');})
                            ->orWhere(function($ready){$ready->where('status','Siap Assignment')->whereNotNull('verified_by')->whereDoesntHave('assignments');});
                    });
            })->orWhere(fn($reopened)=>$reopened->where('status','Reopen'));
        });
        if(filled($filters['period']??null)){
            $period=(int)$filters['period'];
            $q->whereBetween('created_at',[now()->startOfDay()->subDays($period-1),now()->endOfDay()]);
        }
        if(filled($filters['vendor_id']??null))$q->where(fn($vendor)=>$vendor->where('vendor_id',$filters['vendor_id'])->orWhere('recommended_vendor_id',$filters['vendor_id']));
        if(filled($filters['input_by']??null))$q->whereHas('creator',fn($creator)=>$creator->where('role',$filters['input_by']));
        if(filled($filters['from']??null))$q->whereDate('created_at','>=',$filters['from']);
        if(filled($filters['to']??null))$q->whereDate('created_at','<=',$filters['to']);
    }
    if(auth()->user()->role==='cs')$q->where('created_by',auth()->id());
    if(auth()->user()->role==='3pl')$q->whereNotNull('vendor_id')->where('vendor_id',auth()->user()->vendor_id)->whereHas('assignments',fn($assignment)=>$assignment->where('vendor_id',auth()->user()->vendor_id));
    $search=$filters['search']??request('search');
    if(filled($search))$q->where(fn($x)=>$x->where('ticket_no','like','%'.$search.'%')->orWhere('waybill_no','like','%'.$search.'%')->orWhere('third_party_waybill','like','%'.$search.'%'));
    $status=$filters['status']??request('status');
    if(filled($status))$q->where('status',$status);
     $complaints=$q->orderByDesc('updated_at')->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage,['*'],'standard_page')->withQueryString();
     $threeplQuery=Complaint::with(['vendor','reportingVendor','recommendedVendor','creator','evidences','assignments'])
         ->where('source','3PL')
         ->whereNotIn('status',['Closed','Rejected'])
         ->when(filled($filters['threepl_search']??null),function($query)use($filters){$term='%'.$filters['threepl_search'].'%';$query->where(fn($search)=>$search->where('ticket_no','like',$term)->orWhere('waybill_no','like',$term)->orWhere('third_party_waybill','like',$term)->orWhere('category','like',$term)->orWhere('description','like',$term)->orWhereHas('vendor',fn($vendor)=>$vendor->where('name','like',$term)->orWhere('code','like',$term)));})
         ->when(filled($filters['threepl_status']??null),fn($query)=>$query->where('status',$filters['threepl_status']))
         ->when(filled($filters['threepl_vendor_id']??null),fn($query)=>$query->where('reporting_vendor_id',$filters['threepl_vendor_id']))
         ->when(filled($filters['threepl_from']??null),fn($query)=>$query->whereDate('created_at','>=',$filters['threepl_from']))
         ->when(filled($filters['threepl_to']??null),fn($query)=>$query->whereDate('created_at','<=',$filters['threepl_to']))
         ->orderByDesc('updated_at')->orderByDesc('created_at')->orderByDesc('id');
     $threeplComplaints=$threeplQuery->paginate($perPage,['*'],'threepl_page')->withQueryString();
     $historyComplaints=Complaint::with(['vendor','creator','followUps.children.creator'])->where('status','Closed')->whereIn('source',['CS','VM'])->latest('closed_at')->latest('id')->paginate($perPage,['*'],'history_page')->withQueryString();
     return view('complaints.index',['complaints'=>$complaints,'threeplComplaints'=>$threeplComplaints,'historyComplaints'=>$historyComplaints,'title'=>'Daftar Keluhan','description'=>auth()->user()->role==='vm'?'Tentukan jenis keluhan, prioritas, hasil pemeriksaan, bukti verifikasi, dan vendor 3PL.':'Seluruh keluhan yang dapat Anda akses.','ticketListVendors'=>auth()->user()->role==='vm'?Vendor::orderBy('name')->get():collect()]);
 })->middleware('role:vm')->name('complaints.list');
 Route::get('/complaints/monitoring',function(){
    $user=auth()->user();
    $q=Complaint::with(['vendor','creator'])->where('source','<>','3PL');
    if(auth()->user()->role==='vm'&&request()->filled('period')){
        $period=(int)request()->validate(['period'=>'required|in:7,30'])['period'];
        $q->whereBetween('created_at',[now()->startOfDay()->subDays($period-1),now()->endOfDay()]);
    }
    if(request('status')==='all'){
        abort_unless(auth()->user()->role==='vm',403);
    }else{
        $q->whereNotIn('status',['Rejected','Closed'])->where(fn($active)=>$active->where('status','<>','Siap Ditutup')->orWhereDoesntHave('followUps',fn($followUp)=>$followUp->where('status','Completed')));
        if(request()->filled('status'))$q->where('status',request('status'));
    }
    if($user->role==='cs')$q->where(fn($visible)=>$visible
        ->where('source','VM')
        ->orWhere('created_by',$user->id)
        ->orWhereHas('activities',fn($activity)=>$activity->where('action','complaint_linked')->where('user_id',$user->id)));
    if(auth()->user()->role==='3pl')$q->whereNotNull('vendor_id')->where('vendor_id',auth()->user()->vendor_id)->whereHas('assignments',fn($assignment)=>$assignment->where('vendor_id',auth()->user()->vendor_id));
    $q->orderByDesc('updated_at')->orderByDesc('created_at')->orderByDesc('id');
    $threeplComplaints=Complaint::with(['vendor','reportingVendor','creator','followUps.children.creator'])
        ->where('source','3PL')
        ->whereHas('threeplDetails', fn ($detail) => $detail->whereIn('issue_type', ComplaintReport::CS_ISSUES))
        ->whereHas('followUps',fn($followUp)=>$followUp->whereNull('parent_follow_up_id')->where('assigned_cs_id',$user->id))
        ->whereNotIn('status',['Closed','Rejected'])
        ->latest('updated_at')->latest('id')->paginate(15,['*'],'threepl_page')->withQueryString();
    $historyBase=Complaint::with(['vendor','creator','followUps.children.creator'])
        ->where(fn($history)=>$history->where('status','Closed')->orWhere(fn($completed)=>$completed->where('status','Siap Ditutup')->whereHas('followUps',fn($followUp)=>$followUp->where('status','Completed'))))
        ->where(fn($scope)=>$scope->where('source','VM')->orWhere('created_by',$user->id)->orWhereHas('followUps',fn($followUp)=>$followUp->whereNull('parent_follow_up_id')->where('assigned_cs_id',$user->id)))
        ->latest('closed_at')->latest('id');
    $historyComplaints=(clone $historyBase)->where('source','<>','3PL')->paginate(15,['*'],'history_page')->withQueryString();
    $historyThreeplComplaints=(clone $historyBase)
        ->where('source','3PL')->latest('closed_at')->latest('id')->paginate(15,['*'],'threepl_history_page')->withQueryString();
    return view('complaints.index',['complaints'=>$q->paginate(15)->withQueryString(),'threeplComplaints'=>$threeplComplaints,'historyComplaints'=>$historyComplaints,'historyThreeplComplaints'=>$historyThreeplComplaints,'title'=>'Monitoring Keluhan','description'=>'Pantau proses, prioritas, dan sisa SLA keluhan.']);
 })->middleware('role:cs')->name('complaints.monitoring');
 Route::get('/complaints/follow-up',function(){abort_unless(auth()->user()->role==='cs',403);$q=Complaint::where('status','Menunggu Follow-up Customer')->where(fn($scope)=>$scope->where('created_by',auth()->id())->orWhere('source','VM'))->latest();return view('complaints.index',['complaints'=>$q->paginate(15),'title'=>'Tindak Lanjut Pelanggan','description'=>'Keluhan yang membutuhkan tindak lanjut pelanggan.']);})->middleware('role:cs')->name('complaints.followup.index');
Route::get('/vm/verification',function(){
    abort_unless(auth()->user()->role==='vm',403);
    // Tiket yang baru dibuat dari Input Tiket VM dilanjutkan dari form yang sama
    // setelah refresh atau saat VM membuka menu ini kembali. Tiket tidak masuk
    // ke tabel daftar sebagai langkah perantara.
    $pendingVmTicket = Complaint::query()
        ->where('source','VM')
        ->whereNull('verified_by')
        ->whereIn('status',['New','Baru','Menunggu Verifikasi'])
        ->latest('updated_at')->latest('id')->first();
    if($pendingVmTicket)return redirect()->route('complaints.show',$pendingVmTicket);
    return redirect()->route('complaints.list',request()->query());
})->middleware('role:vm')->name('vm.verification');
Route::get('/vm/activity',function(){
    abort_unless(auth()->user()->role==='vm',403);
    $activities=ActivityLog::query()
        ->with(['user:id,name,role','complaint:id,ticket_no,status'])
        ->latest('created_at')
        ->latest('id')
        ->paginate(25)
        ->withQueryString();
    return view('activities.vm-index',['activities'=>$activities]);
})->middleware('role:vm')->name('vm.activities.index');
Route::get('/vm/monitoring',function(){
    abort_unless(auth()->user()->role==='vm',403);
    $filters=request()->validate([
        'search'=>'nullable|string|max:100',
        'category'=>'nullable|string|max:150',
        'vendor_id'=>'nullable|integer|exists:vendors,id',
        'reporting_vendor_id'=>'nullable|integer|exists:vendors,id',
        'priority'=>'nullable|in:Low,Medium,High,Critical',
        'input_by'=>'nullable|integer|exists:users,id',
        'sla_status'=>'nullable|in:warning,breach,on_track,no_deadline',
         'status'=>'nullable|in:New,Reopen,Dalam Penanganan,Diajukan untuk Review VM,Perlu Revisi,Revisi Penanganan,Menunggu Follow-up Customer,Menunggu Informasi CS,Siap Ditutup',
        'period'=>'nullable|in:7,30',
        'from'=>'nullable|date',
        'to'=>'nullable|date|after_or_equal:from',
        'page'=>'nullable|integer|min:1',
    ]);
    $maxWarningHours=max(1,(int)SlaConfiguration::where('active',true)->max('warning_hours'));
    $activeStatuses=['Reopen','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup'];
    // VM-created tickets are immediately part of the shared monitoring queue,
    // including the pre-assignment verification states. CS-created tickets
    // retain the existing assignment-based flow. Both branches query the same
    // complaints rows; no display-only copy is created.
    $vmMonitoringStatuses=['New','Baru','Menunggu Verifikasi','Perlu Revisi Data','Siap Assignment',...$activeStatuses];
    $base=Complaint::query()->where(function($scope)use($activeStatuses,$vmMonitoringStatuses){
        $scope->where(fn($vm)=>$vm->where('source','VM')->whereIn('status',$vmMonitoringStatuses))
            ->orWhere(fn($cs)=>$cs->where('source','CS')->whereHas('assignments')->whereIn('status',$activeStatuses));
    });
    if(filled($filters['period']??null))$base->whereBetween('created_at',[now()->startOfDay()->subDays((int)$filters['period']-1),now()->endOfDay()]);
    $monitoringStats=[
        'total'=>(clone $base)->count(),
        'handling'=>(clone $base)->where('status','Dalam Penanganan')->count(),
        'review'=>(clone $base)->where('status','Diajukan untuk Review VM')->count(),
        'revision'=>(clone $base)->where(fn($revision)=>$revision->whereIn('status',['Perlu Revisi','Revisi Penanganan'])->orWhere(fn($activeRevision)=>$activeRevision->where('status','Dalam Penanganan')->where('threepl_status','Perlu Revisi')))->count(),
        'followup'=>(clone $base)->whereIn('status',['Menunggu Follow-up Customer','Menunggu Informasi CS'])->count(),
        'overdue'=>(clone $base)->whereNotNull('sla_deadline')->where('sla_deadline','<',now())->count(),
    ];
    $query=(clone $base)->with(['vendor','reportingVendor','creator','picUser','assignments','handlings','histories','followUps.children.creator','threeplDetails.vendor','threeplDetails.creator'])
        ->withCount(['messages as unread_messages_count'=>fn($messages)=>$messages->where('internal',false)->where('user_id','<>',auth()->id())->where(fn($target)=>$target->whereNull('recipient_role')->orWhere('recipient_role','vm'))->whereDoesntHave('reads',fn($reads)=>$reads->where('user_id',auth()->id()))])
        ->withCount(['handlings as unread_threepl_updates_count'=>fn($handlings)=>$handlings->whereIn('status',['Update','Submitted'])->whereNull('vm_read_at')]);
    $query->withCount(['followUps as customer_followup_updates_count'=>fn($followUps)=>$followUps->whereNotNull('parent_follow_up_id')->whereNotNull('sent_to_vendor_at')]);
    if(filled($filters['search']??null))$query->where(function($builder)use($filters){$term='%'.$filters['search'].'%';$builder->where('ticket_no','like',$term)->orWhere('waybill_no','like',$term)->orWhere('third_party_waybill','like',$term)->orWhere('agent_name','like',$term)->orWhere('agent_id','like',$term)->orWhere('pic','like',$term)->orWhereHas('vendor',fn($vendor)=>$vendor->where('name','like',$term)->orWhere('code','like',$term));});
    if(filled($filters['category']??null))$query->where('category',$filters['category']);
    if(filled($filters['vendor_id']??null))$query->where('vendor_id',$filters['vendor_id']);
    if(filled($filters['reporting_vendor_id']??null))$query->where('reporting_vendor_id',$filters['reporting_vendor_id']);
    if(filled($filters['priority']??null))$query->where('priority',$filters['priority']);
    if(filled($filters['input_by']??null))$query->where('created_by',$filters['input_by']);
    if(($filters['sla_status']??null)==='warning')$query->whereNotNull('sla_deadline')->whereBetween('sla_deadline',[now(),now()->addHours($maxWarningHours)]);
    elseif(($filters['sla_status']??null)==='breach')$query->whereNotNull('sla_deadline')->where('sla_deadline','<',now());
    elseif(($filters['sla_status']??null)==='on_track')$query->whereNotNull('sla_deadline')->where('sla_deadline','>',now()->addHours($maxWarningHours));
    elseif(($filters['sla_status']??null)==='no_deadline')$query->whereNull('sla_deadline');
     if(filled($filters['status']??null)){
        if($filters['status']==='Perlu Revisi')$query->where(fn($revision)=>$revision->whereIn('status',['Perlu Revisi','Revisi Penanganan'])->orWhere(fn($activeRevision)=>$activeRevision->where('status','Dalam Penanganan')->whereIn('threepl_status',['Perlu Revisi','Perlu Perbaikan'])));
        elseif($filters['status']==='Menunggu Follow-up Customer')$query->whereIn('status',['Menunggu Follow-up Customer','Menunggu Informasi CS']);
        else $query->where('status',$filters['status']);
    }
     if(filled($filters['from']??null))$query->whereDate('created_at','>=',$filters['from']);
     if(filled($filters['to']??null))$query->whereDate('created_at','<=',$filters['to']);
    $complaints=$query
        ->orderByDesc('updated_at')
        ->orderByDesc('created_at')
        ->orderByRaw("CASE WHEN sla_deadline IS NOT NULL AND sla_deadline < ? THEN 0 WHEN sla_deadline IS NOT NULL AND sla_deadline <= ? THEN 1 WHEN status = 'Diajukan untuk Review VM' THEN 2 WHEN status IN ('Perlu Revisi','Revisi Penanganan') OR threepl_status = 'Perlu Revisi' THEN 3 WHEN status IN ('Menunggu Follow-up Customer','Menunggu Informasi CS') THEN 4 ELSE 5 END",[now(),now()->addHours($maxWarningHours)])
        ->orderByDesc('id')
        ->paginate(15)
        ->withQueryString();
    $threeplQuery=Complaint::with(['vendor','reportingVendor','creator','creator.vendor','picUser','assignments','handlings','histories','followUps.children.creator','threeplDetails.vendor','threeplDetails.creator'])
        ->where('source','3PL')->whereIn('status',array_merge(['New','Reopen'],$activeStatuses))
        ->when(filled($filters['search'] ?? null), function ($query) use ($filters) {
            $term='%'.$filters['search'].'%';
            $query->where(fn ($search) => $search->where('ticket_no','like',$term)->orWhere('waybill_no','like',$term)->orWhere('third_party_waybill','like',$term)->orWhere('agent_name','like',$term)->orWhere('category','like',$term)->orWhereHas('vendor',fn ($vendor) => $vendor->where('name','like',$term)->orWhere('code','like',$term)));
        })
        ->when(filled($filters['category'] ?? null), fn ($query) => $query->where('category',$filters['category']))
        ->when(filled($filters['vendor_id'] ?? null), fn ($query) => $query->where('vendor_id',$filters['vendor_id']))
        ->when(filled($filters['reporting_vendor_id'] ?? null), fn ($query) => $query->where('reporting_vendor_id',$filters['reporting_vendor_id']))
        ->when(filled($filters['priority'] ?? null), fn ($query) => $query->where('priority',$filters['priority']))
        ->when(filled($filters['input_by'] ?? null), fn ($query) => $query->where('created_by',$filters['input_by']))
        ->when(($filters['status'] ?? null) === 'Menunggu Follow-up Customer', fn ($query) => $query->whereIn('status',['Menunggu Follow-up Customer','Menunggu Informasi CS']))
        ->when(filled($filters['status'] ?? null) && ($filters['status'] ?? null) !== 'Menunggu Follow-up Customer', fn ($query) => $query->where('status',$filters['status']))
        ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('created_at','>=',$filters['from']))
        ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('created_at','<=',$filters['to']))
        ->when(($filters['sla_status'] ?? null) === 'warning', fn ($query) => $query->whereNotNull('sla_deadline')->whereBetween('sla_deadline',[now(),now()->addHours($maxWarningHours)]))
        ->when(($filters['sla_status'] ?? null) === 'breach', fn ($query) => $query->whereNotNull('sla_deadline')->where('sla_deadline','<',now()))
        ->when(($filters['sla_status'] ?? null) === 'on_track', fn ($query) => $query->whereNotNull('sla_deadline')->where('sla_deadline','>',now()->addHours($maxWarningHours)))
        ->when(($filters['sla_status'] ?? null) === 'no_deadline', fn ($query) => $query->whereNull('sla_deadline'))
        ->orderByDesc('updated_at')->orderByDesc('created_at')->orderByDesc('id');
    $threeplComplaints=$threeplQuery->paginate(15,['*'],'threepl_page')->withQueryString();
    $historyThreeplComplaints=Complaint::with(['vendor','reportingVendor','creator','creator.vendor','followUps.children.creator'])
        ->where('source','3PL')->where('status','Closed')
        ->latest('closed_at')->latest('id')
        ->paginate(15,['*'],'threepl_history_page')->withQueryString();
    return view('complaints.index',[
        'complaints'=>$complaints,
        'threeplComplaints'=>$threeplComplaints,
        'historyThreeplComplaints'=>$historyThreeplComplaints,
        'title'=>'Monitoring Keluhan',
        'description'=>'Pantau hasil penanganan keluhan dari 3PL dan lakukan tindak lanjut.',
        'monitoringStats'=>$monitoringStats,
        'monitoringCategories'=>Category::query()->where('active',true)->orderBy('name')->get(),
        'monitoringVendors'=>Vendor::query()->orderBy('name')->get(),
        'monitoringCreators'=>User::query()->whereIn('id',(clone $base)->select('created_by'))->orderBy('name')->get(['id','name','role']),
        'monitoringWarningHours'=>$maxWarningHours,
        'prioritySlaRules'=>SlaConfiguration::query()->where('active',true)->get()->keyBy('priority'),
    ]);
})->middleware('role:vm')->name('vm.monitoring');
Route::get('/vm/complaints/{complaint}/review',function(Complaint $complaint){
    $reviewableStatuses=['New','Reopen','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup','Closed'];
    $hasAssignment=$complaint->assignments()->exists();
    // Tiket yang dibuat langsung oleh 3PL tidak selalu memiliki assignment;
    // vendor_id tetap menjadi penanda kepemilikan yang dapat ditinjau VM.
    $isDirectThreeplTicket=$complaint->source==='3PL'&&$complaint->vendor_id!==null;
    abort_unless(auth()->user()->role==='vm'
        &&($isDirectThreeplTicket||$hasAssignment||in_array($complaint->status,['New','Reopen'],true))
        &&in_array($complaint->status,$reviewableStatuses,true),404);
    $monitoringQuery=request()->validate([
        'search'=>'nullable|string|max:100',
        'category'=>'nullable|string|max:150',
        'vendor_id'=>'nullable|integer|exists:vendors,id',
        'priority'=>'nullable|in:Low,Medium,High,Critical',
        'input_by'=>'nullable|integer|exists:users,id',
        'sla_status'=>'nullable|in:warning,breach,on_track,no_deadline',
        'status'=>'nullable|in:Reopen,Dalam Penanganan,Diajukan untuk Review VM,Perlu Revisi,Revisi Penanganan,Menunggu Follow-up Customer,Menunggu Informasi CS,Siap Ditutup',
        'period'=>'nullable|in:7,30',
        'from'=>'nullable|date',
        'to'=>'nullable|date|after_or_equal:from',
        'page'=>'nullable|integer|min:1',
    ]);
    $complaint->loadMissing(['threeplDetails.vendor','threeplDetails.creator']);
    wcmsMarkComplaintMessagesRead($complaint,auth()->user());
    $complaint->handlings()->whereIn('status',['Update','Submitted'])->whereNull('vm_read_at')->update(['vm_read_at'=>now()]);
    $complaint->load(['vendor','reportingVendor','creator','picUser','threeplDetails.vendor','threeplDetails.creator','assignments.assigner','assignments.vendor','handlings.user','handlings.reviewer','handlings.evidences.user','evidences.user','histories.user','activities.user','revisions.user','followUps.creator','followUps.assignedCs','followUps.children.creator','roleStatusHistories.user','messages.user','messages.reads','messages.recipients']);
    $activityTimeline=app(\App\Services\ComplaintActivityTimeline::class)->for($complaint);
    return view('complaints.review',['complaint'=>$complaint,'monitoringQuery'=>$monitoringQuery,'activityTimeline'=>$activityTimeline,'csUsers'=>User::query()->where('role','cs')->where('active',true)->orderBy('name')->get(['id','name'])]);
})->middleware('role:vm')->name('vm.complaints.review');
Route::get('/vm/monitoring/export',function(){
    abort_unless(auth()->user()->role==='vm',403);
    $filters=request()->validate([
        'format'=>'nullable|in:csv,xlsx',
        'search'=>'nullable|string|max:100',
        'category'=>'nullable|string|max:150',
        'vendor_id'=>'nullable|integer|exists:vendors,id',
        'priority'=>'nullable|in:Low,Medium,High,Critical',
        'input_by'=>'nullable|integer|exists:users,id',
        'sla_status'=>'nullable|in:warning,breach,on_track,no_deadline',
        'status'=>'nullable|in:Reopen,Dalam Penanganan,Diajukan untuk Review VM,Perlu Revisi,Revisi Penanganan,Menunggu Follow-up Customer,Menunggu Informasi CS,Siap Ditutup',
        'period'=>'nullable|in:7,30',
        'from'=>'nullable|date',
        'to'=>'nullable|date|after_or_equal:from',
    ]);
    $warningHours=max(1,(int)SlaConfiguration::where('active',true)->max('warning_hours'));
    $query=Complaint::with(['vendor','creator','assignments','handlings','histories'])
        ->whereHas('assignments')
        ->whereIn('status',['Reopen','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup']);
    if(!empty($filters['period']))$query->whereBetween('created_at',[now()->startOfDay()->subDays((int)$filters['period']-1),now()->endOfDay()]);
    if(!empty($filters['search']))$query->where(function($builder)use($filters){$term='%'.$filters['search'].'%';$builder->where('ticket_no','like',$term)->orWhere('waybill_no','like',$term)->orWhere('third_party_waybill','like',$term)->orWhere('agent_name','like',$term)->orWhere('agent_id','like',$term)->orWhere('pic','like',$term)->orWhereHas('vendor',fn($vendor)=>$vendor->where('name','like',$term)->orWhere('code','like',$term));});
    if(!empty($filters['category']))$query->where('category',$filters['category']);
    if(!empty($filters['vendor_id']))$query->where('vendor_id',$filters['vendor_id']);
    if(!empty($filters['priority']))$query->where('priority',$filters['priority']);
    if(!empty($filters['input_by']))$query->where('created_by',$filters['input_by']);
    if(($filters['sla_status']??null)==='warning')$query->whereNotNull('sla_deadline')->whereBetween('sla_deadline',[now(),now()->addHours($warningHours)]);
    elseif(($filters['sla_status']??null)==='breach')$query->whereNotNull('sla_deadline')->where('sla_deadline','<',now());
    elseif(($filters['sla_status']??null)==='on_track')$query->whereNotNull('sla_deadline')->where('sla_deadline','>',now()->addHours($warningHours));
    elseif(($filters['sla_status']??null)==='no_deadline')$query->whereNull('sla_deadline');
    if(!empty($filters['status'])){
        if($filters['status']==='Perlu Revisi')$query->whereIn('status',['Perlu Revisi','Revisi Penanganan']);
        elseif($filters['status']==='Menunggu Follow-up Customer')$query->whereIn('status',['Menunggu Follow-up Customer','Menunggu Informasi CS']);
        else $query->where('status',$filters['status']);
    }
    if(!empty($filters['from'])||!empty($filters['to']))$query->whereHas('assignments',function($assignment)use($filters){if(!empty($filters['from']))$assignment->whereDate('assigned_at','>=',$filters['from']);if(!empty($filters['to']))$assignment->whereDate('assigned_at','<=',$filters['to']);});
    if(($filters['format']??'csv')!=='xlsx')return response()->streamDownload(function()use($query,$warningHours){
        $output=fopen('php://output','w');
        fwrite($output,"\xEF\xBB\xBF");
        fputcsv($output,['No. Tiket','No. Resi Wahana','No. Resi 3PL','Nama Agen','ID Agen','Kota Asal Agen','PIC','Jenis Complaint','Nama 3PL','Input Oleh','Prioritas','Status','SLA Deadline','Tanggal Assignment','Tanggal Dibuat','Tanggal Closed','Sisa SLA (detik)','Status SLA']);
        $query->orderByDesc('updated_at')->orderByDesc('id')->chunk(300,function($complaints)use($output,$warningHours){foreach($complaints as $complaint){$assignment=$complaint->assignments->sortByDesc('assigned_at')->first();$remaining=$complaint->sla_deadline?(int)now()->diffInSeconds($complaint->sla_deadline,false):null;$slaLabel=$remaining===null?'Belum ada deadline':($remaining<0?'Breach':($remaining<=$warningHours*3600?'Warning':'Aman'));fputcsv($output,[$complaint->ticket_no,$complaint->waybill_no,$complaint->third_party_waybill,$complaint->agent_name,$complaint->agent_id,$complaint->origin_city?:$complaint->agent_city,$complaint->pic,$complaint->category,$complaint->vendor?->name,$complaint->creator?->name.' ('.strtoupper($complaint->creator?->role??'').')',$complaint->priority,$complaint->status,$complaint->sla_deadline?->format('Y-m-d H:i:s'),$assignment?->assigned_at?->format('Y-m-d H:i:s'),$complaint->created_at?->format('Y-m-d H:i:s'),$complaint->closed_at?->format('Y-m-d H:i:s'),$remaining,$slaLabel]);}}
        );
        fclose($output);
    },'monitoring-complaint-'.now()->format('Ymd-His').'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    return response()->streamDownload(function()use($query,$warningHours){
        $spreadsheet=new Spreadsheet();
        $sheet=$spreadsheet->getActiveSheet();
        $sheet->setTitle('Monitoring VM');
        $sheet->fromArray(['No. Tiket','No. Resi Wahana','No. Resi 3PL','Nama Agen','ID Agen','Kota Asal Agen','PIC','Jenis Complaint','Nama 3PL','Input Oleh','Prioritas','Status','SLA Deadline','Tanggal Assignment','Tanggal Dibuat','Tanggal Closed','Sisa SLA (detik)','Status SLA','Hasil Penanganan','Update Terakhir'],null,'A1');
        $row=2;
        $query->orderByDesc('updated_at')->orderByDesc('id')->chunk(300,function($complaints)use($sheet,$warningHours,&$row){
            foreach($complaints as $complaint){
                $assignment=$complaint->assignments->sortByDesc('assigned_at')->first();
                $handling=$complaint->handlings->sortByDesc('version')->first();
                $remaining=$complaint->sla_deadline?(int)now()->diffInSeconds($complaint->sla_deadline,false):null;
                $slaLabel=$remaining===null?'Belum ada deadline':($remaining<0?'Breach':($remaining<=$warningHours*3600?'Warning':'Aman'));
                $sheet->fromArray([$complaint->ticket_no,$complaint->waybill_no,$complaint->third_party_waybill,$complaint->agent_name,$complaint->agent_id,$complaint->origin_city ?: $complaint->agent_city,$complaint->pic,$complaint->category,$complaint->vendor?->name,$complaint->creator?->name.' ('.strtoupper($complaint->creator?->role??'').')',$complaint->priority,$complaint->status,$complaint->sla_deadline?->format('Y-m-d H:i:s'),$assignment?->assigned_at?->format('Y-m-d H:i:s'),$complaint->created_at?->format('Y-m-d H:i:s'),$complaint->closed_at?->format('Y-m-d H:i:s'),$remaining,$slaLabel,$handling?->action ?: $complaint->handling_action,$complaint->updated_at?->format('Y-m-d H:i:s')],null,'A'.$row++);
            }
        });
        (new Xlsx($spreadsheet))->save('php://output');
        $spreadsheet->disconnectWorksheets();
    },'monitoring-complaint-'.now()->format('Ymd-His').'.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
})->middleware('role:vm')->name('vm.monitoring.export');
Route::get('/3pl/input-keluhan',[ThreeplComplaintReportController::class,'create'])->middleware('role:3pl')->name('3pl.input');
Route::get('/3pl/input-keluhan/waybills', function () {
    $user = auth()->user();
    abort_unless($user->role === '3pl' && $user->vendor_id !== null, 403);
    $term = trim((string) request('q', ''));
    if (mb_strlen($term) < 2) return response()->json(['data' => []]);

    $tickets = Complaint::query()
        ->where('vendor_id', $user->vendor_id)
        ->where(function ($query) use ($term) {
            $query->where('waybill_no', 'like', '%'.$term.'%')
                ->orWhere('third_party_waybill', 'like', '%'.$term.'%');
        })
        ->latest('updated_at')
        ->limit(20)
        ->get(['ticket_no', 'waybill_no', 'third_party_waybill', 'category', 'description'])
        ->map(fn (Complaint $ticket) => [
            'ticket_no' => $ticket->ticket_no,
            'waybill_no' => $ticket->waybill_no,
            'vendor_waybill' => $ticket->third_party_waybill,
            'category' => $ticket->category,
            'description' => $ticket->description,
        ])
        ->values();

    return response()->json(['data' => $tickets]);
})->middleware('role:3pl')->name('3pl.input.waybills');
Route::post('/3pl/input-keluhan',[ThreeplComplaintReportController::class,'store'])->middleware('role:3pl')->name('3pl.input.store');
 Route::get('/3pl/complaints',function(){
    abort_unless(auth()->user()->role==='3pl'&&auth()->user()->vendor_id!==null,403);
    $filters=request()->validate([
        'search'=>'nullable|string|max:100',
        'priority'=>'nullable|in:Low,Medium,High,Critical',
        'status'=>'nullable|in:New,Reopen',
        'from'=>'nullable|date_format:Y-m-d',
        'to'=>'nullable|date_format:Y-m-d|after_or_equal:from',
        'per_page'=>'nullable|in:5,10,25,50',
    ]);
    $vendorId=auth()->user()->vendor_id;
    $scope=Complaint::query()->where('vendor_id',$vendorId)->where(function($owned)use($vendorId){$owned->whereHas('assignments',fn($assignment)=>$assignment->where('vendor_id',$vendorId))->orWhere(fn($input)=>$input->where('source','3PL')->where(function($owner){$owner->where('created_by',auth()->id())->orWhereHas('activities',fn($activity)=>$activity->where('action','vm_push_3pl'));}));})
         ->whereIn('status',['New','Reopen','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup']);
     $newQueue=(clone $scope)->where(fn($new)=>$new->where('status','Reopen')
         ->orWhere(fn($handling)=>$handling->where('status','Dalam Penanganan')
         ->whereNull('accepted_at')
         ->where(fn($queue)=>$queue->whereNull('threepl_status')->orWhereIn('threepl_status',['Baru','Baru Ditugaskan','Tugas Diterima','Menunggu Penanganan'])))
         ->orWhere(fn($input)=>$input->where('source','3PL')->where('status','New')->where(function($owner){$owner->where('created_by',auth()->id())->orWhereHas('activities',fn($activity)=>$activity->where('action','vm_push_3pl'));})));
    $query=(clone $newQueue)->with(['creator','assignments.assigner','assignments.vendor','handlings.user','revisions.user','evidences.user','histories.user','activities.user','roleStatusHistories.user','followUps.children.creator'])
        ->orderByDesc('complaints.updated_at')
        ->orderByDesc(Assignment::query()->select('assigned_at')->whereColumn('complaint_assignments.complaint_id','complaints.id')->where('vendor_id',$vendorId)->orderByDesc('assigned_at')->limit(1))
        ->orderByDesc('complaints.id');
    if(($filters['status']??null)==='New')$query->where(fn($status)=>$status->where('status','Dalam Penanganan')->whereNull('accepted_at')->where(fn($state)=>$state->whereNull('threepl_status')->orWhereIn('threepl_status',['Baru','Baru Ditugaskan','Tugas Diterima','Menunggu Penanganan']))->orWhere(fn($input)=>$input->where('source','3PL')->where('status','New')->where(function($owner){$owner->where('created_by',auth()->id())->orWhereHas('activities',fn($activity)=>$activity->where('action','vm_push_3pl'));})));
    if(filled($filters['search']??null))$query->where(fn($builder)=>$builder->where('ticket_no','like','%'.$filters['search'].'%')->orWhere('waybill_no','like','%'.$filters['search'].'%')->orWhere('third_party_waybill','like','%'.$filters['search'].'%'));
    if(filled($filters['priority']??null))$query->where('priority',$filters['priority']);
    if(filled($filters['from']??null))$query->whereDate('complaints.created_at','>=',$filters['from']);
    if(filled($filters['to']??null))$query->whereDate('complaints.created_at','<=',$filters['to']);
    $perPage=(int)($filters['per_page']??10);
     $historyComplaints=Complaint::with(['reportingVendor','vendor','followUps.children.creator'])
         ->where('source','3PL')->where('vendor_id',$vendorId)->where('status','Closed')
         ->where(fn($owned)=>$owned->where('created_by',auth()->id())->orWhereHas('assignments',fn($assignment)=>$assignment->where('vendor_id',$vendorId)))
         ->latest('closed_at')->latest('id')->paginate($perPage,['*'],'history_page')->withQueryString();
    $inputComplaints=(clone $scope)->where('source','3PL')->where('created_by',auth()->id())->latest('updated_at')->latest('id')->paginate($perPage,['*'],'input_page')->withQueryString();
    return view('complaints.3pl-index',[
        'complaints'=>$query->paginate($perPage)->withQueryString(),
         'inputComplaints'=>$inputComplaints,
         'historyComplaints'=>$historyComplaints,
        'filters'=>$filters,
        'perPage'=>$perPage,
        'categories'=>(clone $scope)->whereNotNull('category')->where('category','<>','')->distinct()->orderBy('category')->pluck('category'),
        'stats'=>[
            'total'=>(clone $scope)->count(),
            'handling'=>(clone $scope)->where('status','Dalam Penanganan')->where('threepl_status','Sedang Ditangani')->count(),
            'revision'=>(clone $scope)->whereIn('status',['Perlu Revisi','Revisi Penanganan'])->count(),
            'submitted'=>(clone $scope)->where('status','Diajukan untuk Review VM')->count(),
        ],
    ]);
 })->middleware('role:3pl')->name('3pl.complaints');
 Route::get('/3pl/monitoring',function(){
    abort_unless(auth()->user()->role==='3pl'&&auth()->user()->vendor_id!==null,403);
     $filters=request()->validate(['search'=>'nullable|string|max:100','category'=>'nullable|string|max:150','status'=>'nullable|in:New,On Process,Dalam Penanganan,Diajukan untuk Review VM,Perlu Revisi,Revisi Penanganan,Menunggu Follow-up Customer,Menunggu Informasi CS,Siap Ditutup','priority'=>'nullable|in:Low,Medium,High,Critical','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from','per_page'=>'nullable|integer|in:10,25,50']);
    $vendorId=auth()->user()->vendor_id;
     $vendorScope=fn()=>Complaint::query()->where('vendor_id',$vendorId)->where(function($owned)use($vendorId){$owned->whereHas('assignments',fn($assignment)=>$assignment->where('vendor_id',$vendorId))->orWhere(fn($input)=>$input->where('source','3PL')->where(function($owner){$owner->where('created_by',auth()->id())->orWhereHas('activities',fn($activity)=>$activity->where('action','vm_push_3pl'));}));});
     $activeStatuses=['On Process','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup'];
     $activeScope=$vendorScope()->where(fn($active)=>$active->whereIn('status',$activeStatuses)->where(fn($state)=>$state->where('status','<>','Dalam Penanganan')->orWhereIn('threepl_status',['Sedang Ditangani','Perlu Revisi','Perlu Perbaikan'])->orWhereHas('handlings',fn($handling)=>$handling->whereIn('status',['Draft','Progress','Submitted'])))->orWhere(fn($input)=>$input->where('source','3PL')->where('status','New')->where(function($owner){$owner->where('created_by',auth()->id())->orWhereHas('activities',fn($activity)=>$activity->where('action','vm_push_3pl'));})));
    $query=(clone $activeScope)
        ->with(['assignments.assigner','assignments.vendor','handlings.user','revisions.user','evidences.user','histories.user','activities.user','roleStatusHistories.user','followUps.children.creator'])
        ->latest('updated_at');
    if(filled($filters['search']??null))$query->where(fn($builder)=>$builder->where('ticket_no','like','%'.$filters['search'].'%')->orWhere('waybill_no','like','%'.$filters['search'].'%')->orWhere('third_party_waybill','like','%'.$filters['search'].'%'));
    if(filled($filters['category']??null))$query->where('category',$filters['category']);
    if(filled($filters['status']??null)){
        if($filters['status']==='Perlu Revisi')$query->where(fn($revision)=>$revision->whereIn('status',['Perlu Revisi','Revisi Penanganan'])->orWhere(fn($activeRevision)=>$activeRevision->where('status','Dalam Penanganan')->where('threepl_status','Perlu Revisi')));
        else $query->where('status',$filters['status']);
    }
    if(filled($filters['priority']??null))$query->where('priority',$filters['priority']);
     if(filled($filters['from']??null)||filled($filters['to']??null))$query->where(function($dateQuery)use($filters){$dateQuery->whereHas('assignments',function($assignment)use($filters){if(filled($filters['from']??null))$assignment->whereDate('assigned_at','>=',$filters['from']);if(filled($filters['to']??null))$assignment->whereDate('assigned_at','<=',$filters['to']);})->orWhere(function($input)use($filters){$input->where('source','3PL');if(filled($filters['from']??null))$input->whereDate('created_at','>=',$filters['from']);if(filled($filters['to']??null))$input->whereDate('created_at','<=',$filters['to']);});});
    $statsScope=$vendorScope();
    $warningHours=max(1,(int)SlaConfiguration::where('active',true)->max('warning_hours'));
    $stats=['on_process'=>(clone $statsScope)->whereIn('status',$activeStatuses)->where(fn($active)=>$active->where('status','<>','Dalam Penanganan')->orWhereIn('threepl_status',['Sedang Ditangani','Perlu Revisi','Perlu Perbaikan']))->count(),
        'revision'=>(clone $statsScope)->where(fn($revision)=>$revision->whereIn('status',['Perlu Revisi','Revisi Penanganan'])->orWhere(fn($activeRevision)=>$activeRevision->where('status','Dalam Penanganan')->where('threepl_status','Perlu Revisi')))->count(),
        'new_updates'=>(clone $activeScope)->whereHas('handlings',fn($handling)=>$handling->where('status','Submitted')->whereNull('review_status'))->count(),
        'sla_warning'=>(clone $activeScope)->whereNotNull('sla_deadline')->whereBetween('sla_deadline',[now(),now()->addHours($warningHours)])->count()];
    $perPage=(int)($filters['per_page']??10);
    return view('complaints.3pl-index',['complaints'=>$query->paginate($perPage)->withQueryString(),'filters'=>$filters,'perPage'=>$perPage,'categories'=>$vendorScope()->whereNotNull('category')->where('category','<>','')->distinct()->orderBy('category')->pluck('category'),'stats'=>$stats,'isMonitoring'=>true]);
 })->middleware('role:3pl')->name('3pl.monitoring');
 Route::get('/3pl/monitoring/export',function(){
    abort_unless(auth()->user()->role==='3pl'&&auth()->user()->vendor_id!==null,403);
    $filters=request()->validate(['search'=>'nullable|string|max:100','category'=>'nullable|string|max:150','status'=>'nullable|in:Dalam Penanganan,Diajukan untuk Review VM,Perlu Revisi,Revisi Penanganan,Menunggu Follow-up Customer,Menunggu Informasi CS,Siap Ditutup','priority'=>'nullable|in:Low,Medium,High,Critical','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
    $vendorId=auth()->user()->vendor_id;
    $query=Complaint::query()->where('vendor_id',$vendorId)->whereHas('assignments',fn($assignment)=>$assignment->where('vendor_id',$vendorId))->whereIn('status',['On Process','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup'])->where(fn($active)=>$active->where('status','<>','Dalam Penanganan')->orWhereIn('threepl_status',['Sedang Ditangani','On Process','Perlu Revisi','Perlu Perbaikan']))->with(['assignments','handlings']);
    if(filled($filters['search']??null))$query->where(fn($builder)=>$builder->where('ticket_no','like','%'.$filters['search'].'%')->orWhere('waybill_no','like','%'.$filters['search'].'%')->orWhere('third_party_waybill','like','%'.$filters['search'].'%'));
    if(filled($filters['category']??null))$query->where('category',$filters['category']);
    if(filled($filters['status']??null)){if($filters['status']==='Perlu Revisi')$query->where(fn($revision)=>$revision->whereIn('status',['Perlu Revisi','Revisi Penanganan'])->orWhere(fn($activeRevision)=>$activeRevision->where('status','Dalam Penanganan')->where('threepl_status','Perlu Revisi')));else $query->where('status',$filters['status']);}
    if(filled($filters['priority']??null))$query->where('priority',$filters['priority']);
    if(filled($filters['from']??null)||filled($filters['to']??null))$query->whereHas('assignments',function($assignment)use($filters){if(filled($filters['from']??null))$assignment->whereDate('assigned_at','>=',$filters['from']);if(filled($filters['to']??null))$assignment->whereDate('assigned_at','<=',$filters['to']);});
    $sheet=(new Spreadsheet())->getActiveSheet();$sheet->setTitle('Monitoring 3PL');$headers=['No. Tiket','No. Resi Wahana','No. Resi 3PL','Jenis Complaint','Tanggal Diterima','Jenis Penanganan Terakhir','Update Terakhir','Priority','SLA / Deadline','Status'];
    foreach($headers as $index=>$heading)$sheet->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index+1).'1',$heading);
    $row=2;foreach($query->orderByDesc('updated_at')->get() as $complaint){$assignment=$complaint->assignments->sortByDesc('assigned_at')->first();$handling=$complaint->handlings->where('status','Submitted')->sortByDesc('version')->first();$values=[$complaint->ticket_no,$complaint->waybill_no,$complaint->third_party_waybill,$complaint->category,$assignment?->assigned_at?->format('Y-m-d H:i'),trim(($handling?->action??'').($handling?->action_other?': '.$handling->action_other:'')),($handling?->submitted_at?:$handling?->created_at)?->format('Y-m-d H:i'),$complaint->priority,$complaint->sla_deadline?->format('Y-m-d H:i'),$complaint->simpleStatusForRole('3pl')];foreach($values as $column=>$value)$sheet->setCellValueExplicit(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column+1).$row,(string)($value??''),\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);$row++;}
    $lastColumn=$sheet->getHighestColumn();$sheet->getStyle('A1:'.$lastColumn.'1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');$sheet->getStyle('A1:'.$lastColumn.'1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FF17365D');$sheet->freezePane('A2');$sheet->setAutoFilter('A1:'.$lastColumn.max(1,$row-1));foreach(range(1,count($headers)) as $column)$sheet->getColumnDimensionByColumn($column)->setWidth(25);
    return response()->streamDownload(fn()=>(new Xlsx($sheet->getParent()))->save('php://output'),'monitoring-3pl-'.now()->format('Ymd-His').'.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
 })->middleware('role:3pl')->name('3pl.monitoring.export');
 Route::get('/3pl/updates',function(){
    abort_unless(auth()->user()->role==='3pl'&&auth()->user()->vendor_id!==null,403);
    return redirect()->route('3pl.monitoring',request()->query());
 })->middleware('role:3pl')->name('3pl.updates');
 Route::get('/customer-follow-ups', function () {
    $user = auth()->user();
    abort_unless(in_array($user->role, ['cs', '3pl'], true), 403);
    $filters = request()->validate(['search' => 'nullable|string|max:100']);
    $term = filled($filters['search'] ?? null) ? '%'.$filters['search'].'%' : null;
    $baseSearch = fn ($q) => $term ? $q->where(fn ($x) => $x->where('ticket_no', 'like', $term)->orWhere('waybill_no', 'like', $term)->orWhere('third_party_waybill', 'like', $term)) : $q;

    if ($user->role === '3pl') {
        $query = FollowUp::query()->whereNotNull('issue_type')->whereNull('parent_follow_up_id')->whereHas('complaint', fn ($q) => $q->where('status', '<>', 'Closed')->where(fn ($scope) => $scope->where('source', '<>', '3PL')->orWhereHas('threeplDetails', fn ($detail) => $detail->whereIn('issue_type', ComplaintReport::CS_ISSUES))))->with(['complaint.vendor', 'creator', 'assignedCs', 'children.creator'])->latest();
        $query->whereHas('complaint', fn ($q) => $q->where('vendor_id', $user->vendor_id)->where(fn ($owned) => $owned->whereHas('assignments', fn ($a) => $a->where('vendor_id', $user->vendor_id))->orWhere(fn ($input) => $input->where('source', '3PL')->where('created_by', $user->id))));
        if ($term) $query->whereHas('complaint', $baseSearch);
        $followUps = $query->paginate(15)->withQueryString();
        return view('follow-ups.index', compact('followUps'));
    }

    $threeplQuery = FollowUp::query()->where(function ($source) { $source->where('follow_up_source', '3PL')->orWhereNull('follow_up_source'); })->whereNotNull('issue_type')->whereNull('parent_follow_up_id')->where('assigned_cs_id', $user->id)->whereNotNull('cs_assigned_at')->whereDoesntHave('children', fn ($child) => $child->where('status', 'Completed'))->whereHas('complaint', fn ($q) => $q->where('status', '<>', 'Closed')->where(fn ($scope) => $scope->where('source', '<>', '3PL')->orWhereHas('threeplDetails', fn ($detail) => $detail->whereIn('issue_type', ComplaintReport::CS_ISSUES))))->with(['complaint.vendor', 'complaint.evidences', 'creator', 'assignedCs', 'children.creator'])->latest();
    if ($term) $threeplQuery->whereHas('complaint', $baseSearch);
    $threeplFollowUps = $threeplQuery->paginate(15, ['*'], 'threepl_page')->withQueryString();

    $vmQuery = Complaint::query()->with(['vendor', 'creator', 'followUps.children.creator', 'evidences'])
        ->where('source', '<>', '3PL')->where('status', 'Menunggu Follow-up Customer')
        ->where(function ($q) use ($user) {
            $q->whereHas('followUps', fn ($followUp) => $followUp->whereNull('parent_follow_up_id')->where('follow_up_source', 'VM'))
              ->orWhereDoesntHave('followUps', fn ($followUp) => $followUp->whereNull('parent_follow_up_id')->whereNotNull('follow_up_source'));
        });
    if ($term) $vmQuery = $baseSearch($vmQuery);
    $vmFollowUps = $vmQuery->latest('updated_at')->paginate(15, ['*'], 'vm_page')->withQueryString();
    $followUps = $threeplFollowUps;
    return view('follow-ups.index', compact('followUps', 'threeplFollowUps', 'vmFollowUps'));
 })->middleware('role:cs,3pl')->name('customer-followups.index');
 Route::post('/3pl/complaints/{complaint}/handling-update', function (Complaint $complaint) {
    $user = auth()->user();
     abort_unless($user->vendor_id && wcmsCanManageComplaint($complaint, $user), 403);
     abort_unless(in_array($complaint->status, ['New','Reopen','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup'], true), 422, 'Tiket ini tidak aktif untuk diperbarui.');
    $data = request()->validate(['progress_status' => 'required|in:Dalam Pengecekan,Sedang Diproses,Dalam Pengiriman,Menunggu Informasi Customer,Paket Terkirim,Gagal Antar,Penanganan Selesai', 'progress_note' => 'required|string|max:5000', 'evidence' => 'nullable|file|mimes:jpg,jpeg,png,gif,webp,mp4,webm,mov|max:51200']);
    DB::transaction(function () use ($complaint, $user, $data): void {
        $locked = Complaint::query()->lockForUpdate()->findOrFail($complaint->id);
         abort_unless($locked->vendor_id === $user->vendor_id && (($locked->source === '3PL' && (int) $locked->created_by === (int) $user->id) || $locked->assignments()->where('vendor_id', $user->vendor_id)->exists()) && in_array($locked->status, ['New','Reopen','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup'], true), 403);
        $version = ((int) $locked->handlings()->max('version')) + 1;
        $handling = $locked->handlings()->create(['user_id' => $user->id, 'vendor_id' => $user->vendor_id, 'version' => $version, 'action' => 'Update Penanganan', 'investigation' => $data['progress_note'], 'progress_status' => $data['progress_status'], 'progress_note' => $data['progress_note'], 'status' => 'Update', 'submitted_at' => now()]);
        if (request()->hasFile('evidence')) {
            $path = request()->file('evidence')->store('evidence', 'public');
            Evidence::create(['complaint_id' => $locked->id, 'handling_id' => $handling->id, 'user_id' => $user->id, 'title' => request()->file('evidence')->getClientOriginalName(), 'path' => $path]);
        }
        ActivityLog::create(['complaint_id' => $locked->id, 'user_id' => $user->id, 'action' => 'threepl_handling_update', 'details' => $data['progress_status'].': '.$data['progress_note']]);
        $followUpRequest = $locked->followUps()->whereNotNull('issue_type')->whereNull('parent_follow_up_id')->whereNotNull('sent_to_vendor_at')->where('follow_up_status', 'Diteruskan ke 3PL')->latest('sent_to_vendor_at')->lockForUpdate()->first();
        if ($followUpRequest) {
            $followUpRequest->update(['follow_up_status' => 'Ditindaklanjuti 3PL']);
            ActivityLog::create(['complaint_id' => $locked->id, 'user_id' => $user->id, 'action' => 'customer_followup_vendor_followed_up', 'details' => $data['progress_status'].': '.$data['progress_note']]);
        }
        $recipients = User::query()->where('role', 'vm')->where('active', true)->get()->merge($locked->creator && $locked->creator->role === 'cs' ? collect([$locked->creator]) : collect());
        $recipients->unique('id')->each(fn (User $recipient) => $recipient->notify(new ComplaintNotification('Update penanganan 3PL', $locked->ticket_no.': '.$data['progress_status'], $locked->id, 'threepl_handling_update')));
    });
    return back()->with('ok', 'Update penanganan tersimpan pada riwayat tiket.');
 })->middleware('role:3pl')->name('3pl.handling.update');
 Route::post('/3pl/customer-follow-ups', function () {
    $user = auth()->user(); abort_unless($user->vendor_id, 403);
    $data = request()->validate(['complaint_id' => 'required|integer|exists:complaints,id', 'request_submission_token' => 'required|uuid', 'issue_type' => 'required|in:Konfirmasi Alamat,Konfirmasi Nomor Telepon,Konfirmasi Penerima,Konfirmasi Jadwal Pengiriman,Informasi Lainnya,ATJ (Alamat Tidak Jelas),Nomor telepon tidak aktif,Nomor telepon tidak dapat dihubungi,Alamat penerima kurang lengkap,Membutuhkan konfirmasi penerima,Kendala lainnya', 'issue_details' => 'required|string|max:5000']);
     $complaint = Complaint::query()->whereKey($data['complaint_id'])->where('vendor_id', $user->vendor_id)->where(function ($owned) use ($user) { $owned->whereHas('assignments', fn ($q) => $q->where('vendor_id', $user->vendor_id))->orWhere(fn ($input) => $input->where('source', '3PL')->where('created_by', $user->id)); })->whereIn('status', ['New','Reopen','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup'])->with(['picUser','creator'])->firstOrFail();
    $existing = FollowUp::query()->where('request_submission_token', $data['request_submission_token'])->first();
    if ($existing) { abort_unless((int) $existing->complaint_id === (int) $complaint->id && (int) $existing->created_by === (int) $user->id, 409); return back()->with('ok', 'Permintaan follow-up sudah terkirim ke CS.'); }
    $cs = $complaint->picUser?->role === 'cs' && $complaint->picUser->active ? $complaint->picUser : ($complaint->creator?->role === 'cs' && $complaint->creator->active ? $complaint->creator : User::query()->where('role', 'cs')->where('active', true)->orderBy('id')->first());
    abort_unless($cs, 422, 'Tidak ada CS aktif yang dapat menerima permintaan follow-up.');
    $details = trim((string) $data['issue_details']);
    $createdFollowUpId=null;
    try {
        DB::transaction(function () use ($complaint, $user, $cs, $data, $details, &$createdFollowUpId): void {
            $now = now();
            $followUp=FollowUp::create(['complaint_id' => $complaint->id, 'created_by' => $user->id, 'assigned_cs_id' => $cs->id, 'cs_assigned_at' => $now, 'request_submission_token' => $data['request_submission_token'], 'method' => 'Permintaan 3PL', 'result' => $details, 'status' => 'Waiting', 'issue_type' => $data['issue_type'], 'issue_details' => $details, 'follow_up_source' => '3PL', 'follow_up_status' => 'Menunggu Konfirmasi CS']);
            $createdFollowUpId=$followUp->id;
            ActivityLog::create(['complaint_id' => $complaint->id, 'user_id' => $user->id, 'action' => 'vendor_customer_followup_requested', 'details' => $data['issue_type'].': '.$details]);
            $cs->notify(new ComplaintNotification('Permintaan follow-up customer baru', $complaint->ticket_no.' membutuhkan konfirmasi customer.', $complaint->id, 'customer_followup_assigned_to_cs'));
        });
    } catch (\Illuminate\Database\QueryException $exception) {
        $existing = FollowUp::query()->where('request_submission_token', $data['request_submission_token'])->first();
        if (!$existing || (int) $existing->complaint_id !== (int) $complaint->id || (int) $existing->created_by !== (int) $user->id) throw $exception;
    }
    $assignedVmIds=$complaint->assignments()->pluck('assigned_by')->filter()->unique()->values();
    $vmRecipients=User::query()->where('role','vm')->where('active',true)->when($assignedVmIds->isNotEmpty(),fn($query)=>$query->whereIn('id',$assignedVmIds))->get();
    $vmRecipients->each(fn(User $vm)=>$vm->notify(new ComplaintNotification('Follow-up CS diminta 3PL',$complaint->ticket_no.' · Resi '.($complaint->waybill_no?:'-').' meminta tindak lanjut customer.',$complaint->id,'customer_followup_requested','customer-followup-request-'.$createdFollowUpId.'-'.$vm->id)));
    return back()->with('ok', 'Permintaan follow-up tersimpan dan dikirim ke CS.');
 })->middleware('role:3pl')->name('customer-followups.store');
 Route::put('/customer-follow-ups/{followUp}', function (FollowUp $followUp, ComplaintWorkflowService $workflow) {
    $user = auth()->user(); $complaint = $followUp->complaint;
      abort_unless(
          $user->role === 'cs'
          && $complaint->status !== 'Closed'
          && !$followUp->parent_follow_up_id
          && $followUp->issue_type
          && (int) $followUp->assigned_cs_id === (int) $user->id
          && $followUp->cs_assigned_at
          && (
              // A CS may complete a follow-up explicitly assigned to them,
              // including requests originating from a 3PL ticket.
              $followUp->follow_up_source === '3PL'
              || $complaint->source === 'VM'
              || (int) $complaint->created_by === (int) $user->id
          ),
          403
      );
     $data = request()->validate(['submission_token' => 'required|uuid', 'result' => 'required|string|max:5000', 'additional_note' => 'nullable|string|max:5000', 'customer_address' => 'nullable|string|max:5000', 'customer_phone' => 'nullable|string|max:100', 'follow_up_status' => 'nullable|in:Berhasil Dikonfirmasi,Tidak Berhasil Dihubungi', 'evidence_file' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240']);
    if (request()->hasFile('evidence_file') && filled($data['evidence_url'] ?? null)) abort(422, 'Pilih upload gambar atau link bukti, bukan keduanya.');
    $existing = FollowUp::where('submission_token', $data['submission_token'])->first();
    if ($existing) { abort_unless((int) $existing->parent_follow_up_id === (int) $followUp->id && (int) $existing->created_by === (int) $user->id, 409); return back()->with('ok', 'Hasil follow-up sudah tersimpan dan dikirim ke 3PL.'); }
    $resultText = trim((string) ($data['result'] ?? '')) ?: 'Customer belum berhasil memberikan informasi yang di butuhkan .';
    try {
        DB::transaction(function () use ($followUp, $complaint, $user, $data, $resultText, $workflow): void {
            $lockedRoot = FollowUp::query()->lockForUpdate()->findOrFail($followUp->id);
            abort_unless(!$lockedRoot->parent_follow_up_id && (int) $lockedRoot->complaint_id === (int) $complaint->id && (int) $lockedRoot->assigned_cs_id === (int) $user->id, 409);
             abort_if($lockedRoot->children()->where('follow_up_status', 'Berhasil Dikonfirmasi')->exists(), 409, 'Hasil follow-up berhasil sudah dikirim.');
            $now = now();
            $result = FollowUp::create(['complaint_id' => $complaint->id, 'parent_follow_up_id' => $lockedRoot->id, 'created_by' => $user->id, 'method' => 'Follow Up CS', 'contacted_at' => $now, 'result' => $resultText, 'customer_address' => trim((string) ($data['customer_address'] ?? '')) ?: null, 'customer_phone' => trim((string) ($data['customer_phone'] ?? '')) ?: null, 'additional_note' => trim((string) ($data['additional_note'] ?? '')) ?: null, 'status' => 'Completed', 'issue_type' => $lockedRoot->issue_type, 'follow_up_status' => $data['follow_up_status'] ?? 'Berhasil Dikonfirmasi', 'sent_to_vendor_at' => $now, 'submission_token' => $data['submission_token']]);
            if (request()->hasFile('evidence_file') || filled($data['evidence_url'] ?? null)) {
                Evidence::create(['complaint_id' => $complaint->id, 'user_id' => $user->id, 'title' => 'Bukti follow-up CS', 'path' => request()->file('evidence_file')?->store('evidence', 'public'), 'url' => $data['evidence_url'] ?? null]);
            }
            $lockedRoot->update(['sent_to_vendor_at' => $now, 'follow_up_status' => 'Sudah Dikonfirmasi CS']);
            $complaint->update(['follow_up_result' => $resultText]);
            ActivityLog::create(['complaint_id' => $complaint->id, 'user_id' => $user->id, 'action' => 'customer_followup_result_recorded', 'details' => 'Hasil komunikasi CS tersimpan pada tiket utama: '.$resultText]);
            ActivityLog::create(['complaint_id' => $complaint->id, 'user_id' => $user->id, 'action' => 'customer_followup_cs_result_sent_to_vendor', 'details' => 'Berhasil Dikonfirmasi: '.$resultText]);
            if ($complaint->source === '3PL') {
                $workflow->autoCloseAfterCsFollowup($complaint, $user, $resultText);
            }
        });
    } catch (\Illuminate\Database\QueryException $exception) {
        $existing = FollowUp::where('submission_token', $data['submission_token'])->first();
        if (!$existing || (int) $existing->parent_follow_up_id !== (int) $followUp->id || (int) $existing->created_by !== (int) $user->id) throw $exception;
    }
    app(\App\Services\ComplaintWorkflowService::class)->notifyCustomerFollowupCompleted($complaint,$resultText);
    return back()->with('ok', $complaint->source === '3PL' ? 'Follow-up CS tersimpan dan tiket otomatis Final Closed.' : 'Hasil follow-up tersimpan dan sudah dikirim langsung ke 3PL.');
 })->middleware('role:cs')->name('customer-followups.update');
 Route::get('/3pl/complaints/{complaint}/review',function(Complaint $complaint){
     abort_unless(auth()->user()->role==='3pl'&&auth()->user()->vendor_id!==null&&wcmsCanManageComplaint($complaint,auth()->user()),403);
    if($complaint->status==='Closed')return redirect()->route('reports.complaint.show',$complaint);
    $complaint->load(['vendor','reportingVendor','creator','picUser','assignments.assigner','assignments.vendor','handlings.user','handlings.reviewer','handlings.evidences.user','histories.user','activities.user','evidences.user','revisions.user','roleStatusHistories.user','followUps.creator','followUps.children.creator']);
    $activityTimeline=app(\App\Services\ComplaintActivityTimeline::class)->for($complaint);
    $draft=$complaint->handlings->where('user_id',auth()->id())->whereIn('status',['Draft','Progress'])->sortByDesc('version')->first();
    return view('complaints.3pl-review',['complaint'=>$complaint,'draft'=>$draft,'activityTimeline'=>$activityTimeline]);
 })->whereNumber('complaint')->middleware('role:3pl')->name('3pl.handling.show');
 Route::get('/3pl/complaints/{complaint}/handling-template',function(Complaint $complaint){
    abort_unless(auth()->user()->role==='3pl'&&auth()->user()->vendor_id!==null&&wcmsCanManageComplaint($complaint,auth()->user()),403);
    $spreadsheet=new Spreadsheet();
    $sheet=$spreadsheet->getActiveSheet();
    $sheet->setTitle('Data Penanganan');
    $headers=\App\Http\Controllers\ThreeplHandlingImportController::SIMPLE_HEADERS;
    foreach($headers as $index=>$header){$column=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index+1);$sheet->setCellValueExplicit($column.'1',$header,\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);$sheet->getStyle($column.'2:'.$column.'501')->getNumberFormat()->setFormatCode('@');$sheet->getColumnDimension($column)->setAutoSize(true);}
    foreach(['A'=>20,'B'=>36,'C'=>38,'D'=>48,'E'=>42] as $column=>$width)$sheet->getColumnDimension($column)->setWidth($width);
    $sheet->setCellValueExplicit('A2',(string)$complaint->ticket_no,\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    \App\Http\Controllers\ThreeplHandlingImportController::configureActionDropdown($spreadsheet,$sheet,'B');
    $lastColumn=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
    $sheet->getStyle('A1:'.$lastColumn.'1')->applyFromArray(['font'=>['name'=>'Arial','size'=>11,'bold'=>true,'color'=>['rgb'=>'FFFFFF']],'fill'=>['fillType'=>\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,'startColor'=>['rgb'=>'651D35']],'alignment'=>['vertical'=>\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,'wrapText'=>true]]);
    $sheet->getStyle('A2:'.$lastColumn.'501')->getFont()->setName('Arial')->setSize(10);
    $sheet->getStyle('A2:'.$lastColumn.'501')->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP)->setWrapText(true);
    $sheet->getRowDimension(1)->setRowHeight(34);
    $sheet->freezePane('A2');
    $sheet->setAutoFilter('A1:'.$lastColumn.'501');
    $guide=$spreadsheet->createSheet();
    $guide->setTitle('Petunjuk');
    $guide->fromArray([['PETUNJUK TEMPLATE HASIL PENANGANAN 3PL'],['Isi data pada sheet Data Penanganan dan jangan mengubah nama atau urutan kolom.'],['No. Tiket sudah diisi dari database dan hanya berlaku untuk tiket ini.'],['Pilih Jenis Penanganan dari dropdown. Jika memilih Lainnya, isi kolom Masukkan Jenis Penanganan.'],['Hasil Penanganan wajib diisi. Upload Bukti Penanganan menggunakan URL HTTP/HTTPS jika tersedia (opsional).'],['Waktu penyimpanan dicatat otomatis oleh server.']],null,'A1');
    $guide->getStyle('A1:A6')->getFont()->setName('Arial')->setSize(11);
    $guide->getStyle('A1')->getFont()->setBold(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FF651D35'));
    $guide->getColumnDimension('A')->setWidth(100);
    $guide->getStyle('A1:A6')->getAlignment()->setWrapText(true)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
    $guide->freezePane('A2');
    $spreadsheet->setActiveSheetIndex(0);
    return response()->streamDownload(fn()=>(new Xlsx($spreadsheet))->save('php://output'),'Template_Hasil_Penanganan_3PL.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
 })->whereNumber('complaint')->middleware('role:3pl')->name('3pl.handling.template');
 Route::post('/3pl/complaints/{complaint}/handling',function(Complaint $complaint,ComplaintWorkflowService $workflow){
    abort_unless(auth()->user()->role==='3pl'&&auth()->user()->vendor_id!==null&&wcmsCanManageComplaint($complaint,auth()->user()),403);
    $intent=request()->validate(['intent'=>'required|in:progress,submit','source'=>'nullable|in:manual,monitoring','input_method'=>'nullable|in:manual']);
    $monitoringUpdate=($intent['source']??null)==='monitoring';
    $payload=request()->only(['action_detail','action','action_other','handling_category','progress_status','progress_note','investigation','handling_note','follow_up']);$payload['action_detail']=$payload['action_detail']??$payload['investigation']??null;$payload['input_method']='manual';$payload['is_draft']=$intent['intent']==='progress';
    if($monitoringUpdate){
        validator($payload,['action'=>'required|string|in:'.implode(',',\App\Models\Handling::THREEPL_HANDLING_TYPES),'action_other'=>['required_if:action,Lainnya','nullable','string','max:500']])->validate();
        $payload['investigation']='Jenis penanganan: '.$payload['action'].($payload['action']==='Lainnya'&&filled($payload['action_other'])?' — '.$payload['action_other']:'');
        $payload['action_detail']=$payload['investigation'];
    }else{
        validator($payload,['handling_category'=>'nullable|string|max:100','action'=>'required|string|in:'.implode(',',\App\Models\Handling::actionOptions()),'action_other'=>['required_if:action,Lainnya','nullable','string','max:500'],'progress_status'=>'nullable|string|in:'.implode(',',\App\Models\Handling::RESULT_OPTIONS),'progress_note'=>['required_if:progress_status,Lainnya','nullable','string','max:5000'],'investigation'=>[$intent['intent']==='progress'?'nullable':'required','string','max:5000'],'handling_note'=>'nullable|string|max:5000','follow_up'=>'nullable|string|max:5000'])->validate();
    }
    $attachment=request()->validate(['evidence_method'=>'nullable|in:none,file','evidence_title'=>'nullable|string|max:200','evidence_description'=>'nullable|string|max:2000','evidence_files'=>'required_if:evidence_method,file|nullable|array|min:1|max:10','evidence_files.*'=>'file|mimes:jpg,jpeg,png,gif,webp,mp4,webm,mov|max:51200']);
    $storedPaths=[];
    try{
        DB::transaction(function()use($complaint,$workflow,$intent,$monitoringUpdate,$payload,$attachment,&$storedPaths){
            $evidences=[];
            $locked=Complaint::query()->lockForUpdate()->findOrFail($complaint->id);
             abort_unless(wcmsCanManageComplaint($locked,auth()->user()),403);
             // Status dan kewenangan update divalidasi terpusat oleh
             // ComplaintWorkflowService. Route hanya menangani upload dan
             // transaksi request agar tidak ada validasi status ganda yang
             // menolak tiket aktif secara keliru.
            if(array_key_exists('third_party_waybill',$payload)&&filled($payload['third_party_waybill']))$locked->update(['third_party_waybill'=>trim($payload['third_party_waybill'])]);
            if(($attachment['evidence_method']??'none')==='file'){
                 $currentAssignment=$locked->assignments()->where('vendor_id',auth()->user()->vendor_id)->orderByDesc('assigned_at')->orderByDesc('id')->first();
                foreach(request()->file('evidence_files',[]) as $index=>$file){
                    $storedPath=$file->store('evidence','public');
                    if(!$storedPath)throw \Illuminate\Validation\ValidationException::withMessages(['evidence_files'=>'File bukti gagal disimpan. Coba unggah kembali.']);
                    $storedPaths[]=$storedPath;
                     $evidence=Evidence::create(['complaint_id'=>$locked->id,'assignment_id'=>$currentAssignment?->id,'user_id'=>auth()->id(),'title'=>filled($attachment['evidence_title']??null)?$attachment['evidence_title'].' '.($index+1):$file->getClientOriginalName(),'description'=>$attachment['evidence_description']??null,'path'=>$storedPath]);
                    wcmsRecordEvidenceUpload($evidence);
                    $evidences[]=$evidence;
                }
            }
            if($monitoringUpdate || $intent['intent']==='progress'){
                // Update dari halaman Monitoring selalu menjadi riwayat
                // progres baru. Jangan mengubahnya menjadi submit formal,
                // supaya 3PL dapat mengirim update berkali-kali selama tiket
                // masih aktif.
                if($monitoringUpdate)$payload['is_draft']=false;
                $workflow->saveThreeplProgress($locked,auth()->user(),$payload);
            }else{
                $workflow->submit($locked,auth()->user(),$payload);
            }
            $handlingId=$locked->handlings()->where('user_id',auth()->id())->orderByDesc('version')->value('id');
            foreach($evidences as $evidence)$evidence->update(['handling_id'=>$handlingId]);
        });
    }catch(\Throwable $exception){if($storedPaths)Storage::disk('public')->delete($storedPaths);throw $exception;}
    return redirect()->route($monitoringUpdate?'3pl.monitoring':($intent['intent']==='progress'?'3pl.complaints':'3pl.monitoring'))->with('ok',$monitoringUpdate?'Update penanganan berhasil disimpan pada tiket yang sama.':($intent['intent']==='progress'?'Draft hasil penanganan tersimpan; tiket tetap berada pada daftar Complaint Saya.':'Penanganan terkirim ke VM dan tiket dipindahkan ke Monitoring & Bukti.'));
 })->whereNumber('complaint')->middleware('role:3pl')->name('3pl.handling.save');
 Route::get('/3pl/handling/import/template',function(){
    abort_unless(auth()->user()->role==='3pl'&&auth()->user()->vendor_id!==null,403);
    $spreadsheet=new Spreadsheet();
    $sheet=$spreadsheet->getActiveSheet();
    $sheet->setTitle('Data Penanganan');
    $headers=\App\Http\Controllers\ThreeplHandlingImportController::SIMPLE_HEADERS;
    foreach($headers as $index=>$header){$column=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index+1);$sheet->setCellValueExplicit($column.'1',$header,\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);$sheet->getStyle($column.'2:'.$column.'501')->getNumberFormat()->setFormatCode('@');$sheet->getColumnDimension($column)->setAutoSize(true);}
    foreach(['A'=>20,'B'=>36,'C'=>38,'D'=>48,'E'=>42] as $column=>$width)$sheet->getColumnDimension($column)->setWidth($width);
    \App\Http\Controllers\ThreeplHandlingImportController::configureActionDropdown($spreadsheet,$sheet,'B');
    $lastColumn=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
    $sheet->getStyle('A1:'.$lastColumn.'1')->applyFromArray(['font'=>['name'=>'Arial','size'=>11,'bold'=>true,'color'=>['rgb'=>'FFFFFF']],'fill'=>['fillType'=>\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,'startColor'=>['rgb'=>'651D35']],'alignment'=>['vertical'=>\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,'wrapText'=>true]]);
    $sheet->getStyle('A2:'.$lastColumn.'501')->getFont()->setName('Arial')->setSize(10);
    $sheet->getStyle('A2:'.$lastColumn.'501')->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP)->setWrapText(true);
    $sheet->getRowDimension(1)->setRowHeight(34);
    $sheet->freezePane('A2');
    $sheet->setAutoFilter('A1:'.$lastColumn.'501');
    $guide=$spreadsheet->createSheet();
    $guide->setTitle('Petunjuk');
    $guide->fromArray([['PETUNJUK TEMPLATE HASIL PENANGANAN 3PL'],['Isi satu baris untuk setiap tiket dan jangan mengubah nama atau urutan kolom.'],['Pilih Jenis Penanganan dari dropdown. Jika memilih Lainnya, isi kolom Masukkan Jenis Penanganan.'],['Hasil Penanganan wajib diisi. Upload Bukti Penanganan menggunakan URL HTTP/HTTPS jika tersedia (opsional).'],['Pastikan No. Tiket ditulis sesuai tiket yang ditugaskan kepada vendor Anda. Waktu penyimpanan dicatat otomatis oleh server.']],null,'A1');
    $guide->getStyle('A1:A5')->getFont()->setName('Arial')->setSize(11);
    $guide->getStyle('A1')->getFont()->setBold(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FF651D35'));
    $guide->getColumnDimension('A')->setWidth(100);
    $guide->getStyle('A1:A5')->getAlignment()->setWrapText(true)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
    $guide->freezePane('A2');
    $spreadsheet->setActiveSheetIndex(0);
    return response()->streamDownload(fn()=>(new Xlsx($spreadsheet))->save('php://output'),'template-update-penanganan-3pl.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
 })->middleware('role:3pl')->name('3pl.handling.import.template');
 Route::post('/3pl/handling/import/preview',[\App\Http\Controllers\ThreeplHandlingImportController::class,'preview'])->middleware('role:3pl')->name('3pl.handling.import.preview.submit');
 Route::get('/3pl/handling/import/preview/{token}',[\App\Http\Controllers\ThreeplHandlingImportController::class,'show'])->middleware('role:3pl')->name('3pl.handling.import.preview');
 Route::post('/3pl/handling/import',[\App\Http\Controllers\ThreeplHandlingImportController::class,'commit'])->middleware('role:3pl')->name('3pl.handling.import');
 Route::get('/3pl/evidence',function(){
    abort_unless(auth()->user()->role==='3pl'&&auth()->user()->vendor_id!==null,403);
    $filters=request()->validate(['search'=>'nullable|string|max:100']);
    $query=Evidence::query()->with(['complaint','user','assignment'])->whereHas('complaint',fn($complaint)=>$complaint->where('vendor_id',auth()->user()->vendor_id)->whereHas('assignments',fn($assignment)=>$assignment->where('vendor_id',auth()->user()->vendor_id)))->where(function($evidence){$evidence->whereNull('assignment_id')->orWhereHas('assignment',fn($assignment)=>$assignment->where('vendor_id',auth()->user()->vendor_id));});
    $total=(clone $query)->count();
    if(filled($filters['search']??null))$query->where(function($builder)use($filters){$term=$filters['search'];$builder->where('title','like','%'.$term.'%')->orWhere('description','like','%'.$term.'%')->orWhereHas('complaint',fn($complaint)=>$complaint->where('ticket_no','like','%'.$term.'%')->orWhere('waybill_no','like','%'.$term.'%')->orWhere('third_party_waybill','like','%'.$term.'%'));});
    return view('evidence.3pl-index',['evidences'=>$query->latest()->paginate(12)->withQueryString(),'filters'=>$filters,'total'=>$total]);
 })->middleware('role:3pl')->name('3pl.evidence.index');
 Route::get('/reports',function(){
    abort_unless(in_array(auth()->user()->role,['cs','vm','3pl']),403);
    $filters=request()->validate(['search'=>'nullable|string|max:100','month'=>'nullable|integer|min:1|max:12','year'=>'nullable|integer|min:2000|max:'.now()->year]);
    $closedScope=wcmsClosedComplaintQuery(auth()->user());
    $availableYears=(clone $closedScope)->selectRaw(wcmsClosingDatePartSql('year').' AS closing_year')->distinct()->orderByDesc('closing_year')->pluck('closing_year')->filter();
    $oldestYear=(int)($availableYears->min()??now()->year);
    $years=collect(range(max(2000,$oldestYear),now()->year))->sortDesc()->values();
    $query=wcmsClosedComplaintQuery(auth()->user(),$filters)
        ->with(['vendor','reportingVendor','handlings','closure','closures','histories','followUps.children.creator','evidences'])
        ->orderByRaw('COALESCE(closed_at, updated_at) DESC')
        ->orderByDesc('id');
    if(auth()->user()->role==='3pl'){
        $historyScope=wcmsClosedComplaintQuery(auth()->user());
        $avgResolutionExpression=DB::connection()->getDriverName()==='sqlite'
            ? "AVG(strftime('%s', closed_at) - strftime('%s', created_at))"
            : 'AVG(TIMESTAMPDIFF(SECOND, created_at, closed_at))';
        $summary=[
            'total'=>(clone $historyScope)->count(),
            'closed'=>(clone $historyScope)->where('status','Closed')->count(),
            'month'=>(clone $historyScope)->whereRaw('COALESCE(closed_at, updated_at) >= ?', [now()->startOfMonth()])->count(),
            'avg_resolution_seconds'=>(clone $historyScope)->whereNotNull('closed_at')->whereNotNull('created_at')->selectRaw($avgResolutionExpression.' AS avg_resolution_seconds')->value('avg_resolution_seconds'),
        ];
        return view('reports.3pl-index',['complaints'=>$query->paginate(15)->withQueryString(),'filters'=>$filters,'years'=>$years,'summary'=>$summary]);
    }
    $standardComplaints=(clone $query)->where('source','<>','3PL')->paginate(15,['*'],'standard_page')->withQueryString();
    $threeplHistoryComplaints=(clone $query)->where('source','3PL')->paginate(15,['*'],'threepl_page')->withQueryString();
    return view('reports.index',[
        'complaints'=>$standardComplaints,
        'threeplHistoryComplaints'=>$threeplHistoryComplaints,
        'filters'=>$filters,
        'years'=>$years,
        'vendorPerformance'=>auth()->user()->role==='vm' ? app(\App\Services\VendorPerformanceService::class)->summarize() : collect(),
        'summary'=>[
            'total'=>(clone $closedScope)->count(),
            'today'=>(clone $closedScope)->whereRaw('DATE(COALESCE(closed_at, updated_at)) = ?', [today()->toDateString()])->count(),
            'month'=>(clone $closedScope)->whereRaw('COALESCE(closed_at, updated_at) >= ?', [now()->startOfMonth()])->count(),
            'recent'=>(clone $closedScope)->whereRaw('COALESCE(closed_at, updated_at) >= ?', [now()->subDays(29)->startOfDay()])->count(),
        ],
    ]);
 })->middleware('role:cs,vm,3pl')->name('reports.index');
 Route::get('/reports/complaints.xlsx',function(){
    abort_unless(in_array(auth()->user()->role,['vm','3pl']),403);
    $filters=request()->validate(['search'=>'nullable|string|max:100','month'=>'nullable|integer|min:1|max:12','year'=>'nullable|integer|min:2000|max:'.now()->year]);
    $query=wcmsClosedComplaintQuery(auth()->user(),$filters);
    if(!$query->exists())return back()->with('info','Tidak ada complaint Final/Closed pada filter tersebut. Tidak ada data untuk diunduh.');
    $complaints=$query->with(['vendor','handlings','closure','closures','histories','evidences.user'])->orderByRaw('COALESCE(closed_at, updated_at) DESC')->orderByDesc('id')->get();
    $headers=array_keys(wcmsComplaintReportRows(new Complaint()));
    $sheet=(new Spreadsheet())->getActiveSheet();$sheet->setTitle('Riwayat Closed');
    foreach($headers as $column=>$heading)$sheet->setCellValueExplicit(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column+1).'1',$heading,\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    $row=2;foreach($complaints as $complaint){foreach(array_values(wcmsComplaintReportRows($complaint)) as $column=>$value)$sheet->setCellValueExplicit(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column+1).$row,(string)$value,\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);$row++;}
    $lastColumn=$sheet->getHighestColumn();$sheet->getStyle('A1:'.$lastColumn.'1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');$sheet->getStyle('A1:'.$lastColumn.'1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FF2458C6');$sheet->freezePane('A2');$sheet->setAutoFilter('A1:'.$lastColumn.max(1,$row-1));
    foreach(range(1,count($headers)) as $column)$sheet->getColumnDimensionByColumn($column)->setWidth(25);
    $path=tempnam(storage_path('app'),'wcms-report-');(new Xlsx($sheet->getParent()))->save($path);
    return response()->download($path,'riwayat-complaint-closed-'.now()->format('Ymd-His').'.xlsx')->deleteFileAfterSend();
 })->middleware('role:vm,3pl')->name('reports.xlsx');
 Route::get('/reports/complaints/{complaint}/download',function(Complaint $complaint){
    abort_unless(auth()->user()->role==='3pl',403);
    $scoped=wcmsClosedComplaintQuery(auth()->user())->whereKey($complaint->id)->with(['vendor','handlings','closure','closures','histories','evidences.user'])->firstOrFail();
    $rows=wcmsComplaintReportRows($scoped);$sheet=(new Spreadsheet())->getActiveSheet();$sheet->setTitle('Detail Complaint');
    $sheet->setCellValue('A1','LAPORAN RIWAYAT COMPLAINT CLOSED');$sheet->mergeCells('A1:B1');$sheet->getStyle('A1')->getFont()->setBold(true)->setSize(15)->getColor()->setARGB('FF18365F');$sheet->getStyle('A1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFEAF2FF');
    $row=3;foreach($rows as $label=>$value){$sheet->setCellValueExplicit('A'.$row,$label,\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);$sheet->setCellValueExplicit('B'.$row,(string)$value,\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);$row++;}
    $sheet->getStyle('A3:A'.($row-1))->getFont()->setBold(true)->getColor()->setARGB('FF315580');$sheet->getColumnDimension('A')->setWidth(31);$sheet->getColumnDimension('B')->setWidth(72);$sheet->getStyle('B3:B'.($row-1))->getAlignment()->setWrapText(true);
    $path=tempnam(storage_path('app'),'wcms-ticket-');(new Xlsx($sheet->getParent()))->save($path);
    return response()->download($path,'complaint-'.$scoped->ticket_no.'-closed.xlsx')->deleteFileAfterSend();
 })->whereNumber('complaint')->middleware('role:3pl')->name('reports.complaint.download');
 Route::get('/reports/complaints/{complaint}',function(Complaint $complaint){
    abort_unless(auth()->user()->role==='3pl',403);
    $scoped=wcmsClosedComplaintQuery(auth()->user())->whereKey($complaint->id)->with(['vendor','handlings.user','closure','closures','histories.user','activities.user','assignments.assigner','assignments.vendor','evidences.user','revisions.user','roleStatusHistories.user'])->firstOrFail();
    $activityTimeline=app(\App\Services\ComplaintActivityTimeline::class)->for($scoped);
    return view('reports.3pl-detail',['complaint'=>$scoped,'reportRows'=>wcmsComplaintReportRows($scoped),'activityTimeline'=>$activityTimeline]);
 })->whereNumber('complaint')->middleware('role:3pl')->name('reports.complaint.show');

 // Keep the SLA endpoints available for existing bookmarks and forms; the
 // configuration screen is no longer linked from the VM navigation.
 Route::get('/admin/sla',fn()=>view('admin.sla',['rules'=>SlaConfiguration::orderByRaw("CASE priority WHEN 'Low' THEN 1 WHEN 'Medium' THEN 2 WHEN 'High' THEN 3 WHEN 'Critical' THEN 4 ELSE 5 END")->get()]))->middleware('role:vm')->name('sla.index');
 Route::put('/admin/sla',function(){
    $data=request()->validate(['rules'=>'required|array|min:1','rules.*.priority'=>'required|in:Low,Medium,High,Critical|distinct','rules.*.warning_hours'=>'required|integer|min:0|max:8760']);
    DB::transaction(function () use ($data) {
        foreach ($data['rules'] as $rule) {
            $hours = SlaConfiguration::HOURS_BY_PRIORITY[$rule['priority']];
            if ((int) $rule['warning_hours'] >= $hours) {
                throw (\Illuminate\Validation\ValidationException::withMessages([
                    'rules' => 'Waktu warning harus lebih singkat dari durasi SLA.',
                ]));
            }
            SlaConfiguration::updateOrCreate(
                ['priority' => $rule['priority']],
                ['hours' => $hours, 'warning_hours' => $rule['warning_hours'], 'active' => true],
            );
        }
    });
    return back()->with('ok','Konfigurasi SLA berhasil disimpan      .');
 })->middleware('role:vm')->name('sla.update');

 
});  
    
