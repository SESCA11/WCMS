<?php
namespace App\Services;
use App\Models\{ActivityLog,Assignment,Closure,Complaint,ComplaintReport,Handling,Revision,SlaConfiguration,StatusHistory,User,Vendor};
use App\Notifications\ComplaintNotification; use Illuminate\Support\Facades\DB; use Illuminate\Validation\ValidationException;
class ComplaintWorkflowService {
 private const THREEPL_UPDATE_STATUSES=['New','Baru','Reopen','Dalam Penanganan','On Process','Perlu Revisi','Revisi Penanganan'];
 private const THREEPL_DETAIL_UPDATE_STATUSES=['Reopen','New','Baru','Baru Ditugaskan','Tugas Diterima','Menunggu Penanganan','Sedang Ditangani','On Process','Perlu Revisi','Perlu Perbaikan'];

 private function assertThreeplUpdateAuthority(Complaint $c,User $u):void
 {
     if($u->role!=='3pl'||$u->vendor_id===null||(int)$c->vendor_id!==(int)$u->vendor_id)throw ValidationException::withMessages(['status'=>'Tiket bukan bagian dari vendor Anda.']);
     $hasAssignment=$c->assignments()->where('vendor_id',$u->vendor_id)->exists();
     $isDirectTicket=$c->source==='3PL'&&(int)$c->created_by===(int)$u->id;
     $isVmPushedTicket=$c->source==='3PL'&&$c->activities()->where('action','vm_push_3pl')->exists();
     if(!$hasAssignment&&!$isDirectTicket&&!$isVmPushedTicket)throw ValidationException::withMessages(['status'=>'Tiket belum ditugaskan kepada vendor Anda atau bukan tiket input langsung akun ini.']);
 }

 private function assertThreeplUpdateStatus(Complaint $c):void
 {
     if($c->status==='Closed'||$c->closed_at!==null)throw ValidationException::withMessages(['status'=>'Tiket Final Closed dan tidak dapat menerima pembaruan. Gunakan Reopen melalui VM jika diperlukan.']);
     if(in_array($c->status,['Diajukan untuk Review VM','Menunggu Verifikasi Hasil'],true)||$c->threepl_status==='Menunggu Review')throw ValidationException::withMessages(['status'=>'Penanganan sedang menunggu keputusan VM.']);
     if(in_array($c->status,['Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup'],true))throw ValidationException::withMessages(['status'=>'Tiket sedang menunggu tindakan role lain sesuai workflow.']);
     if(!in_array($c->status,self::THREEPL_UPDATE_STATUSES,true)||!in_array($c->threepl_status,self::THREEPL_DETAIL_UPDATE_STATUSES,true)&&$c->threepl_status!==null)throw ValidationException::withMessages(['status'=>'Tiket belum berada pada tahap penanganan 3PL yang dapat diperbarui.']);
 }

 public function sendToVerification(Complaint $c,User $u):void
 {
     if($u->role!=='vm')throw ValidationException::withMessages(['status'=>'Hanya VM yang dapat mengirim tiket ke antrean verifikasi.']);
     DB::transaction(function()use($c,$u){
         $locked=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         if(!in_array($locked->source,['CS','VM'],true)||!in_array($locked->status,['New','Baru'],true)||$locked->verified_by!==null)
             throw ValidationException::withMessages(['status'=>'Hanya tiket New yang belum diverifikasi yang dapat dikirim ke antrean verifikasi.']);
         $this->transition($locked,'Menunggu Verifikasi',$u,'Tiket dikirim VM ke antrean verifikasi.');
         $locked->setRoleStatus('vm','Menunggu Verifikasi',$u);
         ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'action'=>'sent_to_verification','details'=>'Tiket dikirim VM ke antrean verifikasi.']);
     });
     User::query()->where('role','vm')->where('active',true)->whereKeyNot($u->id)->each(
         fn(User $reviewer)=>$reviewer->notify(new ComplaintNotification('Tiket menunggu verifikasi',$c->ticket_no.' dikirim ke antrean verifikasi oleh VM.',$c->id))
     );
 }
 public function reject(Complaint $c,User $u,string $note=''):void{if($u->role!=='vm'||$c->status!=='Menunggu Verifikasi')throw ValidationException::withMessages(['status'=>'Tiket tidak dapat dikembalikan.']);if(blank($note))throw ValidationException::withMessages(['note'=>'Alasan mengembalikan data wajib diisi.']);DB::transaction(function()use($c,$u,$note){$c->update(['verified_by'=>$u->id,'verification_note'=>$note]);Revision::create(['complaint_id'=>$c->id,'user_id'=>$u->id,'type'=>'data','reason'=>$note,'fields'=>'']);$this->transition($c,'Perlu Revisi Data',$u,$note);$c->setRoleStatus('vm','Perlu Revisi',$u,$note);$c->setRoleStatus('cs','Perlu Revisi',$u,$note);$c->creator()->firstOrFail()->notify(new ComplaintNotification('Complaint perlu diperbaiki',$c->ticket_no.': '.$note,$c->id));});}
 private function transition(Complaint $c,string $to,User $u,?string $note=null):void{$from=$c->status;$c->update(['status'=>$to]);StatusHistory::create(['complaint_id'=>$c->id,'user_id'=>$u->id,'from_status'=>$from,'to_status'=>$to,'note'=>$note]);ActivityLog::create(['complaint_id'=>$c->id,'user_id'=>$u->id,'action'=>'status_transition','from_status'=>$from,'to_status'=>$to,'details'=>"$from -> $to: $note"]);}
 public function verify(Complaint $c,User $u,bool $complete,string $note='',array $fields=[]):void{if($u->role!=='vm'||$c->status!=='Menunggu Verifikasi')throw ValidationException::withMessages(['status'=>'Tiket tidak dapat diverifikasi.']);if(!$complete&&blank($note))throw ValidationException::withMessages(['note'=>'Alasan mengembalikan data wajib diisi.']);DB::transaction(function()use($c,$u,$complete,$note,$fields){$c->update(['verified_by'=>$u->id,'verification_note'=>$note]);if(!$complete)Revision::create(['complaint_id'=>$c->id,'user_id'=>$u->id,'type'=>'data','reason'=>$note,'fields'=>implode(',',$fields)]);$this->transition($c,$complete?'Siap Assignment':'Perlu Revisi Data',$u,$note);if($complete){$c->setRoleStatus('vm','Terverifikasi',$u);$c->setRoleStatus('cs','Terverifikasi',$u);}else{$c->setRoleStatus('vm','Perlu Revisi',$u,$note);$c->setRoleStatus('cs','Perlu Revisi',$u,$note);}});}
 public function assign(Complaint $c,User $u,Vendor $v,?int $hours,string $instruction,?string $thirdPartyWaybill=null,?string $priority=null):void
 {
     DB::transaction(function () use ($c,$u,$v,$hours,$instruction,$thirdPartyWaybill,$priority) {
         $c=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         $v=Vendor::query()->whereKey($v->id)->lockForUpdate()->firstOrFail();
         if($u->role!=='vm'||!in_array($c->status,['Siap Assignment','Reopen'],true)||!$c->verified_by||($c->status==='Siap Assignment'&&$c->missingInitialData())||!$c->category||!($priority??$c->priority)||!$v->active||($thirdPartyWaybill!==null&&mb_strlen(trim($thirdPartyWaybill))>100)){
             throw ValidationException::withMessages(['assignment'=>'Syarat assignment belum terpenuhi atau tiket sudah memiliki assignment.']);
         }

         $thirdPartyWaybill=filled($thirdPartyWaybill)
             ? trim($thirdPartyWaybill)
             : (filled($c->third_party_waybill) ? trim((string)$c->third_party_waybill) : null);
         $priority = $priority ?? $c->priority;
         $hours = SlaConfiguration::HOURS_BY_PRIORITY[$priority] ?? null;
         $assignedAt = now('Asia/Jakarta');
         $deadline = $hours !== null ? $assignedAt->copy()->addHours($hours) : null;
         if($c->recommended_vendor_id && (int)$c->recommended_vendor_id !== (int)$v->id){
             $recommendedVendor=Vendor::query()->find($c->recommended_vendor_id);
             ActivityLog::create(['complaint_id'=>$c->id,'user_id'=>$u->id,'action'=>'recommended_vendor_overridden','details'=>'VM mengganti rekomendasi 3PL CS dari '.($recommendedVendor?->name ?: 'vendor tidak tersedia').' menjadi '.$v->name.' sebelum assignment.']);
         }
         $assignment=Assignment::create(['complaint_id'=>$c->id,'vendor_id'=>$v->id,'assigned_by'=>$u->id,'third_party_waybill'=>$thirdPartyWaybill,'instruction'=>$instruction,'assigned_at'=>$assignedAt,'deadline'=>$deadline,'sla_hours'=>$hours]);
         $c->update(['vendor_id'=>$v->id,'priority'=>$priority,'third_party_waybill'=>$thirdPartyWaybill,'sla_deadline'=>$deadline,'sla_status'=>$hours !== null ? 'On Track' : null,'handling_instruction'=>$instruction]);
         $assignmentMessage=$c->ticket_no.' ditugaskan kepada '.$v->name.'. Dikirim: '.$assignedAt->format('d/m/Y H:i').'.';
         $this->transition($c,'Dalam Penanganan',$u,'Assignment ke '.$v->name.'.');
         $c->setRoleStatus('cs','Dalam Penanganan',$u);
         $c->setRoleStatus('vm','Menunggu Penanganan',$u);
         $c->setRoleStatus('3pl','Baru',$u);
         User::where('role','3pl')->where('active',true)->where('vendor_id',$v->id)->each(fn($x)=>$x->notify(new ComplaintNotification('Assignment baru',$assignmentMessage,$c->id)));
         $csRecipients=User::query()->where('role','cs')->where('active',true)->where(function($query)use($c){
             $query->where('id',$c->created_by)->orWhere('id',$c->pic_user_id);
         })->get();
         $csRecipients->each(fn(User $recipient)=>$recipient->notify(new ComplaintNotification('Complaint di-assign ke 3PL',$assignmentMessage,$c->id,'assignment_created','assignment-'.$assignment->id)));
     });
 }
 public function accept(Complaint $c,User $u):void
 {
     DB::transaction(function () use ($c,$u) {
         $locked=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         if($u->role!=='3pl'||$u->vendor_id===null||(int)$u->vendor_id!==(int)$locked->vendor_id||!$locked->assignments()->where('vendor_id',$u->vendor_id)->exists()||!in_array($locked->status,['Reopen','Dalam Penanganan'],true)||$locked->accepted_at){
             throw ValidationException::withMessages(['status'=>'Complaint tidak dapat diterima. Periksa assignment atau muat ulang halaman.']);
         }
         if($locked->status==='Reopen')$this->transition($locked,'Dalam Penanganan',$u,'3PL menerima kembali tiket setelah Reopen.');
         $locked->update(['accepted_at'=>now(),'accepted_by'=>$u->id]);
         $locked->setRoleStatus('3pl','Sedang Ditangani',$u);
         $locked->setRoleStatus('vm','Dalam Penanganan',$u);
         $locked->setRoleStatus('cs','Dalam Penanganan',$u);
         ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'action'=>'accepted','details'=>'Complaint diterima 3PL']);
         $assignment=$locked->assignments()->where('vendor_id',$u->vendor_id)->latest('assigned_at')->first();
         $reviewer=$assignment?User::query()->where('role','vm')->where('active',true)->find($assignment->assigned_by):null;
         if($reviewer)DB::afterCommit(fn()=> $reviewer->notify(new ComplaintNotification('3PL mulai menangani',$locked->ticket_no.' mulai ditangani oleh '.$u->name.'.',$locked->id)));
     });
 }
 public function saveThreeplProgress(Complaint $c,User $u,array $data):void
 {
     $isDraft=($data['is_draft']??false)===true;
     DB::transaction(function()use($c,$u,$data,$isDraft){
         $locked=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         $this->assertThreeplUpdateAuthority($locked,$u);
         $this->assertThreeplUpdateStatus($locked);
         if($locked->status==='On Process')$locked->update(['status'=>'Dalam Penanganan']);
         if($locked->threepl_status==='On Process')$locked->setRoleStatus('3pl','Sedang Ditangani',$u);
         if(!$isDraft&&!$locked->accepted_at){
             if(in_array($locked->status,['New','Baru','Reopen'],true))$this->transition($locked,'Dalam Penanganan',$u,'3PL mulai menangani tiket inputannya.');
             $locked->update(['accepted_at'=>now(),'accepted_by'=>$u->id]);
             $locked->setRoleStatus('vm','Dalam Penanganan',$u);
             $locked->setRoleStatus('cs','Dalam Penanganan',$u);
             ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'action'=>'accepted','details'=>'Complaint mulai ditangani saat progres pertama disimpan.']);
             $assignment=$locked->assignments()->where('vendor_id',$u->vendor_id)->latest('assigned_at')->first();
             $reviewer=$assignment?User::query()->where('role','vm')->where('active',true)->find($assignment->assigned_by):null;
             if($reviewer)DB::afterCommit(fn()=> $reviewer->notify(new ComplaintNotification('3PL mulai menangani',$locked->ticket_no.' mulai ditangani oleh '.$u->name.'.',$locked->id)));
         }
         if(!$isDraft&&!in_array($locked->threepl_status,['Sedang Ditangani','On Process','Perlu Revisi','Perlu Perbaikan'],true))$locked->setRoleStatus('3pl','Sedang Ditangani',$u);
         elseif(!$isDraft&&$locked->threepl_status==='On Process')$locked->setRoleStatus('3pl','Sedang Ditangani',$u);
         $this->validateHandlingDetails($data, ! $isDraft);
         $attributes=$this->handlingAttributes($data)+['status'=>$isDraft?'Draft':'Progress','submitted_at'=>now()];
         $version=($locked->handlings()->max('version')??0)+1;
         $locked->handlings()->create($attributes+['vendor_id'=>$locked->vendor_id,'user_id'=>$u->id,'version'=>$version]);
         if(!$isDraft&&in_array($locked->status,['Perlu Revisi','Revisi Penanganan'],true)){
             $this->transition($locked,'Dalam Penanganan',$u,'3PL melanjutkan perbaikan balasan VM.');
             $locked->setRoleStatus('3pl','Sedang Ditangani',$u);
             $locked->setRoleStatus('vm','Dalam Penanganan',$u);
             $locked->setRoleStatus('cs','Dalam Penanganan',$u);
         }
         ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'action'=>$isDraft?'handling_draft_saved':'handling_progress_saved','details'=>($isDraft?'Draft':'Push').' penanganan #'.$version.' ('.$attributes['action'].') '.($isDraft?'disimpan':'dikirim oleh 3PL').'.']);
     });
     if(!$isDraft){
         $assignment=$c->assignments()->where('vendor_id',$u->vendor_id)->latest('assigned_at')->first();
         $reviewer=$assignment?User::query()->where('role','vm')->where('active',true)->find($assignment->assigned_by):null;
         $version=(int) $c->handlings()->where('user_id',$u->id)->max('version');
         if($reviewer)DB::afterCommit(fn()=> $reviewer->notify(new ComplaintNotification('Update penanganan 3PL',$c->ticket_no.' menerima push penanganan baru dari '.$u->name.'.',$c->id,'threepl_handling_update','handling-'.$c->id.'-'.$version)));
     }
 }
 public function updateThreeplProgress(Complaint $c,User $u,string $nextStatus,string $reason=''):void
 {
     if($u->role!=='3pl'||$nextStatus!=='Sedang Ditangani')throw ValidationException::withMessages(['status'=>'Status 3PL hanya dapat diubah menjadi Dalam Penanganan.']);
     DB::transaction(function()use($c,$u,$nextStatus,$reason){
         $locked=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         if((int)$locked->vendor_id!==(int)$u->vendor_id||!$locked->assignments()->where('vendor_id',$u->vendor_id)->exists()||!in_array($locked->status,['Reopen','Dalam Penanganan','On Process','Perlu Revisi','Revisi Penanganan'],true)||!$locked->accepted_at)throw ValidationException::withMessages(['status'=>'Tugas harus diterima dan masih aktif untuk mengubah status penanganan.']);
         $current=$locked->threepl_status?:'Tugas Diterima';
         $allowed=match($current){'Baru','Baru Ditugaskan','Tugas Diterima','Menunggu Penanganan','On Process','Perlu Revisi','Perlu Perbaikan'=>['Sedang Ditangani'],default=>[]};
         if(!in_array($nextStatus,$allowed,true))throw ValidationException::withMessages(['status'=>'Transisi status 3PL tersebut tidak diperbolehkan.']);
         $locked->setRoleStatus('3pl',$nextStatus,$u,blank($reason)?null:trim($reason));
         if($nextStatus==='Sedang Ditangani'){
             $locked->setRoleStatus('vm','Dalam Penanganan',$u);
             $locked->setRoleStatus('cs','Dalam Penanganan',$u);
         }
         ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'action'=>'threepl_status_changed','details'=>$current.' → '.$nextStatus.(filled($reason)?': '.$reason:'')]);
     });
 }
 public function submit(Complaint $c,User $u,array $data):void
 {
     DB::transaction(function () use ($c,$u,$data) {
         $locked=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         $this->assertThreeplCanSubmit($locked,$u);
         if(!$locked->accepted_at)$locked->update(['accepted_at'=>now(),'accepted_by'=>$u->id]);
         if(in_array($locked->status,['New','Reopen'],true))$this->transition($locked,'Dalam Penanganan',$u,'3PL mengirim penanganan pertama.');
         if(!in_array($locked->threepl_status,['Reopen','New','Baru','Baru Ditugaskan','Tugas Diterima','Menunggu Penanganan','Sedang Ditangani','On Process','Perlu Revisi','Perlu Perbaikan',null],true))throw ValidationException::withMessages(['status'=>'Tiket tidak dapat dikirim karena status penanganan 3PL sudah selesai atau tidak valid.']);
         $checklist=$data['checklist']??[];
         $this->validateHandlingDetails($data);
         $investigation=trim((string)$data['investigation']);
          $version=($locked->handlings()->max('version')??0)+1;
          $attributes=$this->handlingAttributes($data)+['checklist'=>$checklist,'status'=>'Submitted','submitted_at'=>now()];
          Handling::create($attributes+['complaint_id'=>$locked->id,'vendor_id'=>$locked->vendor_id,'user_id'=>$u->id,'version'=>$version]);
         $locked->revisions()->where('type','handling')->where('status','Open')->update(['status'=>'Closed']);
         $locked->update(['handling_result'=>$investigation,'handling_action'=>$data['action'],'submitted_at'=>now(),'submitted_by'=>$u->id]);
          if(($data['legacy_review_flow']??false)===true){
              $this->transition($locked,'Diajukan untuk Review VM',$u,'Hasil penanganan diajukan melalui alur lama.');
              $locked->setRoleStatus('cs','Menunggu Verifikasi Hasil',$u);
              $locked->setRoleStatus('vm','Menunggu Verifikasi Hasil',$u);
              $locked->setRoleStatus('3pl','Menunggu Review',$u);
          }else{
              $locked->setRoleStatus('cs','Dalam Penanganan',$u);
              $locked->setRoleStatus('vm','Dalam Penanganan',$u);
              $locked->setRoleStatus('3pl','Sedang Ditangani',$u);
              ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'action'=>'handling_progress_saved','details'=>'Push hasil penanganan #'.$version.' ('.$data['action'].') dikirim ke VM.']);
          }
     });
     $assignment=$c->assignments()->latest('assigned_at')->first();
     $reviewer=$assignment?User::query()->where('role','vm')->where('active',true)->find($assignment->assigned_by):null;
     $notificationTitle=($data['legacy_review_flow']??false)===true?'Review diperlukan':'Update penanganan 3PL';
     $notificationBody=($data['legacy_review_flow']??false)===true
         ? $c->ticket_no.' telah mengirim hasil penanganan untuk direview.'
         : $c->ticket_no.' menerima hasil penanganan baru dari '.$u->name.'.';
     $version=(int) $c->handlings()->where('user_id',$u->id)->max('version');
     if($reviewer)DB::afterCommit(fn()=> $reviewer->notify(new ComplaintNotification($notificationTitle,$notificationBody,$c->id,'threepl_handling_update','handling-'.$c->id.'-'.$version)));
 }

 private function assertThreeplCanSubmit(Complaint $c, User $u): void
 {
     if ($u->role !== '3pl' || $u->vendor_id === null || (int) $u->vendor_id !== (int) $c->vendor_id) {
         throw ValidationException::withMessages(['status' => 'Anda tidak memiliki akses ke tiket vendor ini.']);
     }

     if ($c->status === 'Closed' || $c->closed_at !== null) {
         throw ValidationException::withMessages(['status' => 'Tiket sudah ditutup dan tidak dapat menerima penanganan baru.']);
     }

     if (! in_array($c->status, ['New', 'Baru', 'Reopen', 'Dalam Penanganan', 'On Process', 'Perlu Revisi', 'Revisi Penanganan'], true)) {
         throw ValidationException::withMessages(['status' => 'Tiket belum berada pada tahap yang dapat menerima penanganan 3PL. Status saat ini: '.($c->status ?: 'belum ditentukan').'.']);
     }

     $isDirectTicket = $c->source === '3PL' && (int) $c->created_by === (int) $u->id;
     $isVmPushedTicket = $c->source === '3PL' && $c->activities()->where('action', 'vm_push_3pl')->exists();
     $isAssignedTicket = $c->assignments()->where('vendor_id', $u->vendor_id)->exists();

     if (! $isDirectTicket && ! $isVmPushedTicket && ! $isAssignedTicket) {
         throw ValidationException::withMessages(['status' => 'Tiket belum ditugaskan kepada vendor Anda atau bukan tiket input langsung akun ini.']);
     }
 }

 private function validateHandlingDetails(array $data, bool $requireInvestigation = true): void
 {
     if(!in_array($data['action']??'',Handling::actionOptions(),true))throw ValidationException::withMessages(['action'=>'Pilih tindakan penanganan yang tersedia.']);
     if(blank($data['action_other']??null)&&($data['action']??null)==='Lainnya')throw ValidationException::withMessages(['action_other'=>'Tindakan penanganan lainnya wajib diisi.']);
     if($requireInvestigation&&blank($data['investigation']??null))throw ValidationException::withMessages(['investigation'=>'Hasil pengecekan wajib diisi.']);
 }

 private function handlingAttributes(array $data): array
 {
     $action=$data['action'];
     $inputMethod=$data['input_method']??'manual';
     return [
         'action_detail'=>trim((string)($data['action_detail']??$action)),
         'handling_category'=>trim((string)($data['handling_category']??''))?:null,
         'action'=>$action,
         'action_other'=>$action==='Lainnya'?trim((string)$data['action_other']):null,
         'investigation'=>trim((string)$data['investigation']),
         'handling_note'=>trim((string)($data['handling_note']??''))?:null,
         'follow_up'=>trim((string)($data['follow_up']??''))?:null,
         'progress_status'=>trim((string)($data['progress_status']??''))?:null,
         'progress_note'=>trim((string)($data['progress_note']??''))?:null,
         'input_method'=>in_array($inputMethod,['manual','excel'],true)?$inputMethod:'manual',
         'obstacle'=>trim((string)($data['obstacle']??''))?:null,
     ];
 }
 public function review(Complaint $c,User $u,string $decision,string $note,bool $followUp=false):void
 {
     if($u->role!=='vm')throw ValidationException::withMessages(['status'=>'Hanya VM yang dapat mereview hasil penanganan.']);
     if(!in_array($decision,['close','revise','followup','csinfo'],true))throw ValidationException::withMessages(['decision'=>'Keputusan review tidak valid.']);
     if(blank($note))throw ValidationException::withMessages(['note'=>'Catatan review wajib diisi.']);

     DB::transaction(function()use($c,$u,$decision,$note,$followUp){
         $locked=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         $canReviewDirectNew=$locked->source==='3PL'&&$locked->status==='New'&&in_array($decision,['followup','csinfo'],true);
         if(!$canReviewDirectNew&&!in_array($locked->status,['Reopen','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup'],true))throw ValidationException::withMessages(['status'=>'Tiket tidak dapat ditindaklanjuti karena statusnya sudah berubah atau ditutup.']);
         $locked->update(['review_note'=>$note,'follow_up_required'=>$decision==='followup'||$followUp]);
         if($decision==='revise'){
             $report=$locked->handlings()->where('status','Submitted')->orderByDesc('version')->first();
             if(!$report||in_array($report->review_status,['Accepted','Revision Requested'],true))throw ValidationException::withMessages(['decision'=>'Laporan terbaru sudah diperiksa atau tidak tersedia. Muat ulang tiket sebelum meminta revisi.']);
             $report->update(['reviewed_by'=>$u->id,'reviewed_at'=>now(),'review_status'=>'Revision Requested','revision_reason'=>$note]);
             Revision::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'type'=>'handling','reason'=>$note,'status'=>'Open']);
             if($locked->status!=='Dalam Penanganan')$this->transition($locked,'Dalam Penanganan',$u,'VM meminta revisi laporan 3PL: '.$note);
             ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'action'=>'handling_revision_requested','details'=>'VM meminta revisi laporan 3PL. Status tiket dikembalikan ke proses penanganan. Alasan: '.$note]);
             $locked->setRoleStatus('vm','Perlu Perbaikan',$u,$note);
             $locked->setRoleStatus('cs','Dalam Penanganan',$u,$note);
             $locked->setRoleStatus('3pl','Perlu Revisi',$u,$note);
             User::where('role','3pl')->where('active',true)->where('vendor_id',$locked->vendor_id)->each(fn($x)=>$x->notify(new ComplaintNotification('Revisi penanganan',$locked->ticket_no,$locked->id)));
             return;
         }
         if($decision==='followup'){
             $this->transition($locked,'Menunggu Follow-up Customer',$u,$note);
             $locked->setRoleStatus('vm','Menunggu Tindak Lanjut CS',$u,$note);
             $locked->setRoleStatus('cs','Perlu Tindak Lanjut Pelanggan',$u,$note);
             $locked->setRoleStatus('3pl','Selesai',$u);
             // Keep the VM request as an explicit, append-only follow-up record.
             // The status transition remains unchanged for the existing workflow.
             $pendingVmRequest = $locked->followUps()
                 ->whereNull('parent_follow_up_id')
                 ->where('follow_up_source', 'VM')
                 ->whereDoesntHave('children', fn ($child) => $child->where('status', 'Completed'))
                 ->latest('created_at')->first();
             if (! $pendingVmRequest) {
                 $locked->followUps()->create([
                     'created_by' => $u->id,
                     'method' => 'Follow Up VM',
                     'result' => $note,
                     'status' => 'Waiting',
                     'issue_type' => 'Follow Up dari VM',
                     'issue_details' => $note,
                     'follow_up_source' => 'VM',
                     'follow_up_status' => 'Menunggu Konfirmasi CS',
                     'request_submission_token' => (string) \Illuminate\Support\Str::uuid(),
                 ]);
             }
             return;
         }
         if($decision==='csinfo'){
             $this->transition($locked,'Menunggu Informasi CS',$u,$note);
             $locked->setRoleStatus('vm','Menunggu Konfirmasi CS',$u,$note);
             $locked->setRoleStatus('cs','Menunggu Konfirmasi',$u,$note);
             $locked->setRoleStatus('3pl','Selesai',$u);
             return;
         }
         $report=$locked->handlings()->where('status','Submitted')->orderByDesc('version')->first();
         if($report)$report->update(['reviewed_by'=>$u->id,'reviewed_at'=>now(),'review_status'=>'Accepted','revision_reason'=>null]);
         $locked->revisions()->where('type','handling')->where('status','Open')->update(['status'=>'Closed']);
         $closedAt=now();
         Closure::create(['complaint_id'=>$locked->id,'closed_by'=>$u->id,'evaluation'=>$note,'closing_note'=>$note,'closed_at'=>$closedAt]);
         $locked->update(['closed_at'=>$closedAt]);
         $this->transition($locked,'Closed',$u,$note);
         $locked->setRoleStatus('vm','Selesai',$u,$note);
         $locked->setRoleStatus('cs','Selesai',$u,$note);
         $locked->setRoleStatus('3pl','Selesai',$u,$note);
     });
     if($decision==='close'){
         if($c->vendor_id)User::where('role','3pl')->where('active',true)->where('vendor_id',$c->vendor_id)->each(fn($user)=>$user->notify(new ComplaintNotification('Complaint ditutup',$c->ticket_no.' telah disetujui dan ditutup oleh VM.',$c->id)));
         if($c->creator()->where('role','cs')->exists())$c->creator()->firstOrFail()->notify(new ComplaintNotification('Complaint ditutup',$c->ticket_no.' telah selesai ditangani.',$c->id));
     }
 }

 public function directThreeplAction(Complaint $c, User $u, string $action, string $note): void
 {
     if ($u->role !== 'vm') throw ValidationException::withMessages(['status' => 'Hanya VM yang dapat memproses tiket 3PL.']);
     if (!in_array($action, ['followup_3pl', 'followup_cs', 'close'], true)) throw ValidationException::withMessages(['decision' => 'Aksi tiket 3PL tidak valid.']);

     DB::transaction(function () use ($c, $u, $action, $note): void {
         $locked = Complaint::query()->with('threeplDetails')->lockForUpdate()->findOrFail($c->id);
         if ($locked->source !== '3PL' || !$locked->threeplDetails || !in_array($locked->status, ['New', 'Reopen'], true)) {
             throw ValidationException::withMessages(['status' => 'Tiket bukan tiket input langsung 3PL yang masih aktif.']);
         }
         $wasReopened = $locked->status === 'Reopen';
         if ($action === 'followup_cs' && ! ComplaintReport::isCsIssue($locked->threeplDetails->issue_type)) {
             throw ValidationException::withMessages(['decision' => 'Jenis kendala ini ditujukan ke VM dan tidak boleh masuk ke Follow Up Customer CS.']);
         }
         if ($action === 'close') {
             $now = now();
             $fromStatus = $locked->status;
             Closure::create(['complaint_id' => $locked->id, 'closed_by' => $u->id, 'evaluation' => $note, 'closing_note' => $note, 'closed_at' => $now]);
             $locked->update(['status' => 'Closed', 'closed_at' => $now, 'review_note' => $note]);
             $locked->histories()->create(['user_id' => $u->id, 'from_status' => $fromStatus, 'to_status' => 'Closed', 'note' => $note]);
             $locked->setRoleStatus('vm', 'Selesai', $u, $note);
             $locked->setRoleStatus('3pl', 'Selesai', $u, $note);
             $locked->setRoleStatus('cs', 'Selesai', $u, $note);
             ActivityLog::create(['complaint_id' => $locked->id, 'user_id' => $u->id, 'action' => 'complaint_closed', 'details' => 'Tiket input langsung 3PL ditutup VM: '.$note]);
             return;
         }

         $recipientRole = $action === 'followup_cs' ? 'cs' : '3pl';
         $locked->messages()->create(['user_id' => $u->id, 'body' => trim($note), 'internal' => false, 'recipient_role' => $recipientRole]);
         if ($action === 'followup_cs') {
             $assignedCs = User::query()->where('role', 'cs')->where('active', true)->orderBy('id')->first();
             if (!$assignedCs) throw ValidationException::withMessages(['followup_cs' => 'Tidak ada akun CS aktif untuk menerima follow-up.']);
             $followUp = $locked->followUps()->whereNull('parent_follow_up_id')->lockForUpdate()->first();
             if ($followUp) $followUp->update(['assigned_cs_id' => $assignedCs->id, 'cs_assigned_at' => now(), 'issue_details' => trim($note), 'follow_up_status' => 'Menunggu Konfirmasi CS']);
             ActivityLog::create(['complaint_id' => $locked->id, 'user_id' => $u->id, 'action' => 'cs_followup_requested', 'details' => 'Follow-up CS dibuat tanpa mengubah SLA tujuan tiket.']);
         }
         ActivityLog::create(['complaint_id' => $locked->id, 'user_id' => $u->id, 'action' => $action === 'followup_cs' ? 'vm_push_cs' : 'vm_push_3pl', 'details' => 'Follow-up '.strtoupper($recipientRole).' untuk tiket input 3PL: '.trim($note)]);
         $recipients = User::query()->where('role', $recipientRole)->where('active', true)->when($recipientRole === '3pl', fn ($q) => $q->where('vendor_id', $locked->vendor_id))->get();
         if ($wasReopened) {
             if ($action === 'followup_3pl') {
                 $this->transition($locked, 'Dalam Penanganan', $u, 'Follow-up 3PL dikirim setelah Reopen: '.trim($note));
                 $locked->setRoleStatus('vm', 'Menunggu Penanganan', $u, $note);
                 $locked->setRoleStatus('3pl', 'Baru', $u, $note);
                 $locked->setRoleStatus('cs', 'Dalam Penanganan', $u, $note);
             } elseif ($action === 'followup_cs') {
                 $this->transition($locked, 'Menunggu Follow-up Customer', $u, 'Follow-up CS dikirim setelah Reopen: '.trim($note));
                 $locked->setRoleStatus('vm', 'Menunggu Tindak Lanjut CS', $u, $note);
                 $locked->setRoleStatus('cs', 'Perlu Tindak Lanjut Pelanggan', $u, $note);
                 $locked->setRoleStatus('3pl', 'Selesai', $u, $note);
                 $followUp = $locked->followUps()->whereNull('parent_follow_up_id')->lockForUpdate()->first();
                 $assignedCs = User::query()->where('role', 'cs')->where('active', true)->orderBy('id')->first();
                 if (!$assignedCs) throw ValidationException::withMessages(['followup_cs' => 'Tidak ada akun CS aktif untuk menerima follow-up.']);
                 if ($followUp) {
                     $followUp->update(['assigned_cs_id' => $assignedCs->id, 'cs_assigned_at' => now(), 'issue_details' => trim($note), 'follow_up_status' => 'Menunggu Konfirmasi CS', 'status' => 'Waiting']);
                 } else {
                     \App\Models\FollowUp::create(['complaint_id' => $locked->id, 'created_by' => $u->id, 'assigned_cs_id' => $assignedCs->id, 'cs_assigned_at' => now(), 'request_submission_token' => (string) \Illuminate\Support\Str::uuid(), 'method' => 'Follow Up VM', 'result' => trim($note), 'status' => 'Waiting', 'issue_type' => $locked->threeplDetails->issue_type, 'issue_details' => trim($note), 'follow_up_status' => 'Menunggu Konfirmasi CS']);
                 }
             }
         }
         $recipients->each(fn (User $recipient) => $recipient->notify(new ComplaintNotification('Follow-up tiket '.$locked->ticket_no, trim($note), $locked->id, $action === 'followup_cs' ? 'customer_followup_requested' : 'vm_push_3pl')));
     });
 }

 public function autoCloseAfterCsFollowup(Complaint $c, User $u, string $result): void
 {
     if ($u->role !== 'cs') throw ValidationException::withMessages(['status' => 'Hanya CS yang dapat menyelesaikan follow-up.']);
     DB::transaction(function () use ($c, $u, $result): void {
         $locked = Complaint::query()->lockForUpdate()->findOrFail($c->id);
         if ($locked->source !== '3PL' || $locked->status === 'Closed') throw ValidationException::withMessages(['status' => 'Tiket 3PL sudah ditutup atau tidak valid.']);
         if ($locked->reopened_at !== null && ! $locked->followUps()->whereNotNull('parent_follow_up_id')->where('created_at', '>=', $locked->reopened_at)->exists()) {
             throw ValidationException::withMessages(['status' => 'Hasil follow-up berasal dari siklus sebelum Reopen dan tidak dapat menutup tiket aktif.']);
         }
         $fromStatus = $locked->status;
         $now = now();
         Closure::create(['complaint_id' => $locked->id, 'closed_by' => $u->id, 'evaluation' => $result, 'closing_note' => $result, 'closed_at' => $now]);
         $locked->update(['status' => 'Closed', 'closed_at' => $now, 'follow_up_result' => $result, 'sla_status' => 'Closed']);
         $locked->histories()->create(['user_id' => $u->id, 'from_status' => $fromStatus, 'to_status' => 'Closed', 'note' => 'Follow-up CS berhasil; Final Closed otomatis.']);
         $locked->setRoleStatus('cs', 'Selesai', $u, $result);
         $locked->setRoleStatus('vm', 'Selesai', $u, $result);
         $locked->setRoleStatus('3pl', 'Selesai', $u, $result);
         ActivityLog::create(['complaint_id' => $locked->id, 'user_id' => $u->id, 'action' => 'complaint_closed', 'details' => 'Final Closed otomatis setelah CS mengirim follow-up: '.$result]);
     });
 }
 public function close(Complaint $c,User $u,string $evaluation,string $note):void
 {
     if($u->role!=='vm')throw ValidationException::withMessages(['status'=>'Hanya VM yang dapat menutup complaint.']);
     DB::transaction(function()use($c,$u,$evaluation,$note){
         $locked=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         if($locked->status!=='Siap Ditutup')throw ValidationException::withMessages(['status'=>'Final Close hanya tersedia setelah penanganan diterima dan follow-up customer selesai jika diperlukan.']);
         $latestHandling=$locked->handlings()->where('status','Submitted')->orderByDesc('version')->first();
         if(!$latestHandling||$latestHandling->status!=='Submitted')throw ValidationException::withMessages(['handling'=>'Hasil penanganan terbaru dari 3PL belum diterima.']);
         if($locked->follow_up_required&&!$locked->followUps()->where('status','Completed')->exists())throw ValidationException::withMessages(['follow_up'=>'Follow-up customer belum selesai.']);
         $locked->revisions()->where('status','Open')->where('type','handling')->update(['status'=>'Closed']);
         $closedAt=now();
         Closure::create(['complaint_id'=>$locked->id,'closed_by'=>$u->id,'evaluation'=>$evaluation,'closing_note'=>$note,'closed_at'=>$closedAt]);
         $locked->update(['closed_at'=>$closedAt,'review_note'=>$note]);
         $this->transition($locked,'Closed',$u,$note);
         $locked->setRoleStatus('vm','Selesai',$u,$note);
         $locked->setRoleStatus('cs','Selesai',$u,$note);
         $locked->setRoleStatus('3pl','Selesai',$u,$note);
     });
     if($c->vendor_id){User::where('role','3pl')->where('active',true)->where('vendor_id',$c->vendor_id)->each(fn($user)=>$user->notify(new ComplaintNotification('Complaint ditutup',$c->ticket_no.' telah di-Final Close oleh VM.',$c->id)));}
     if($c->creator()->where('role','cs')->exists())$c->creator()->firstOrFail()->notify(new ComplaintNotification('Complaint ditutup',$c->ticket_no.' telah selesai ditangani.',$c->id));
 }

 public function closeByCsConfirmation(Complaint $c,User $u,string $response):void
 {
     if($u->role!=='cs')throw ValidationException::withMessages(['status'=>'Hanya CS yang dapat melakukan konfirmasi akhir.']);
     DB::transaction(function()use($c,$u,$response){
         $locked=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         if($locked->status==='Closed')throw ValidationException::withMessages(['status'=>'Konfirmasi akhir sudah diproses sebelumnya.']);
         if($locked->status!=='Menunggu Informasi CS')throw ValidationException::withMessages(['status'=>'Tiket tidak sedang menunggu konfirmasi akhir CS.']);
         $now=now();
         Closure::create(['complaint_id'=>$locked->id,'closed_by'=>$u->id,'evaluation'=>$response,'closing_note'=>$response,'closed_at'=>$now]);
         $locked->update(['closed_at'=>$now,'follow_up_result'=>$response,'review_note'=>$response]);
         $locked->followUps()->whereNull('parent_follow_up_id')->whereIn('status',['Waiting','Pending'])->update(['status'=>'Completed','follow_up_status'=>'Selesai']);
         $this->transition($locked,'Closed',$u,'Konfirmasi akhir CS: '.$response);
         $locked->setRoleStatus('cs','Selesai',$u,$response);
         $locked->setRoleStatus('vm','Selesai',$u,$response);
         $locked->setRoleStatus('3pl','Selesai',$u,$response);
         ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'action'=>'customer_followup_completed','details'=>'Konfirmasi akhir CS menutup tiket utama: '.$response]);
     });
     $this->notifyCustomerFollowupCompleted($c,$response);
 }

 public function notifyCustomerFollowupCompleted(Complaint $c,string $result):void
 {
     $ticket=$c->fresh(['creator','assignments','activities']);
     if(!$ticket)return;

     $vmIds=$ticket->assignments->pluck('assigned_by')
         ->merge($ticket->activities->where('action','cs_followup_requested')->pluck('user_id'))
         ->filter()->unique()->values();
     $recipients=User::query()->where('role','vm')->where('active',true)->whereIn('id',$vmIds)->get();

     $origin=$ticket->creator;
     if($origin?->role==='3pl'&&$origin->active)$recipients->push($origin);
     elseif($ticket->vendor_id){
         $vendorUser=User::query()->where('role','3pl')->where('active',true)->where('vendor_id',$ticket->vendor_id)->orderBy('id')->first();
         if($vendorUser)$recipients->push($vendorUser);
     }

     $activityId=$ticket->activities->whereIn('action',['customer_follow_up_completed','customer_followup_completed'])->sortByDesc('id')->first()?->id;
     $activityKey='customer-followup-completed-'.$ticket->id.'-'.($activityId?:sha1($result));
     $message='Tiket '.$ticket->ticket_no.' · Resi '.($ticket->waybill_no?:'-').' · CS menyelesaikan Follow-up Customer pada '.now('Asia/Jakarta')->format('d/m/Y H:i').' WIB. Hasil: '.trim($result);
     $recipients->unique('id')->each(function(User $recipient)use($message,$ticket,$activityKey):void{
         $event=$recipient->role==='vm'?'customer_followup_completed':'customer_followup_cs_result_sent_to_vendor';
         $recipient->notify(new ComplaintNotification('Hasil Follow-up Customer',$message,$ticket->id,$event,$activityKey));
     });
 }

 public function reopen(Complaint $c,User $u,string $reason,?string $followUpCategory=null):void
 {
     if($u->role!=='vm')throw ValidationException::withMessages(['status'=>'Hanya VM yang dapat membuka kembali complaint.']);
     if(blank($reason))throw ValidationException::withMessages(['reopen_reason'=>'Alasan membuka kembali tiket wajib diisi.']);

     DB::transaction(function()use($c,$u,$reason,$followUpCategory){
         $locked=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         if($locked->status!=='Closed'||!$locked->closure()->exists())throw ValidationException::withMessages(['status'=>'Hanya tiket Closed yang memiliki riwayat Final Close yang dapat dibuka kembali.']);
         $vendor=Vendor::query()->whereKey($locked->vendor_id)->first();
         $originalCategory=trim((string)$locked->category);
         $expectedCategory=match (true) {
             strcasecmp($originalCategory,'Push Delivery')===0 => 'Fake POD',
             in_array(strtolower($originalCategory),['return','push return','request return','fake pod return'],true) => 'Fake Return',
             default => null,
         };
         if($followUpCategory!==null && $followUpCategory!==$expectedCategory)throw ValidationException::withMessages(['reopen_category'=>'Kategori tindak lanjut Reopen tidak sesuai dengan jenis complaint asal.']);

         $now=now();
         // Reopen only returns the ticket to VM's assignment queue. The next
         // assignment is an explicit VM decision and may target another 3PL.
         $locked->update([
             'closed_at'=>null,
             'reopen_original_category'=>$originalCategory,
             'reopen_follow_up_category'=>$expectedCategory,
             'reopen_previous_status'=>'Closed',
             'reopened_by'=>$u->id,
             'reopened_at'=>$now,
         ]);
         Revision::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'type'=>'handling','reason'=>$reason,'fields'=>'Reopen setelah Final Close; tindak lanjut: '.$expectedCategory,'status'=>'Open']);
         $this->transition($locked,'Reopen',$u,'Tiket dibuka kembali setelah Final Close: '.$reason);
         $locked->setRoleStatus('vm','Reopen',$u,$reason);
         $locked->setRoleStatus('3pl','Reopen',$u,$reason);
         $locked->setRoleStatus('cs','Reopen',$u,$reason);
         ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'action'=>'complaint_reopened','details'=>'Tiket dibuka kembali oleh VM. Jenis asal: '.$originalCategory.'. Tindak lanjut: '.$expectedCategory.'. Alasan: '.$reason]);

         if($vendor)User::query()->where('role','3pl')->where('vendor_id',$vendor->id)->where('active',true)->each(fn($user)=>$user->notify(new ComplaintNotification('Complaint dibuka kembali',$locked->ticket_no.' masuk antrean assignment VM. Alasan: '.$reason,$locked->id)));
         if($locked->creator()->where('role','cs')->exists())$locked->creator()->firstOrFail()->notify(new ComplaintNotification('Complaint dibuka kembali',$locked->ticket_no.' dibuka kembali untuk penanganan. Alasan: '.$reason,$locked->id));
     });
 }
}
