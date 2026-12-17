<?php
namespace App\Services;
use App\Models\{ActivityLog,Assignment,Closure,Complaint,Handling,Revision,SlaConfiguration,StatusHistory,User,Vendor};
use App\Notifications\ComplaintNotification; use Illuminate\Support\Facades\DB; use Illuminate\Validation\ValidationException;
class ComplaintWorkflowService {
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
 private function transition(Complaint $c,string $to,User $u,?string $note=null):void{$from=$c->status;$c->update(['status'=>$to]);StatusHistory::create(['complaint_id'=>$c->id,'user_id'=>$u->id,'from_status'=>$from,'to_status'=>$to,'note'=>$note]);ActivityLog::create(['complaint_id'=>$c->id,'user_id'=>$u->id,'action'=>'status_transition','details'=>"$from -> $to: $note"]);}
 public function verify(Complaint $c,User $u,bool $complete,string $note='',array $fields=[]):void{if($u->role!=='vm'||$c->status!=='Menunggu Verifikasi')throw ValidationException::withMessages(['status'=>'Tiket tidak dapat diverifikasi.']);if(!$complete&&blank($note))throw ValidationException::withMessages(['note'=>'Alasan mengembalikan data wajib diisi.']);DB::transaction(function()use($c,$u,$complete,$note,$fields){$c->update(['verified_by'=>$u->id,'verification_note'=>$note]);if(!$complete)Revision::create(['complaint_id'=>$c->id,'user_id'=>$u->id,'type'=>'data','reason'=>$note,'fields'=>implode(',',$fields)]);$this->transition($c,$complete?'Siap Assignment':'Perlu Revisi Data',$u,$note);if($complete){$c->setRoleStatus('vm','Terverifikasi',$u);$c->setRoleStatus('cs','Terverifikasi',$u);}else{$c->setRoleStatus('vm','Perlu Revisi',$u,$note);$c->setRoleStatus('cs','Perlu Revisi',$u,$note);}});}
 public function assign(Complaint $c,User $u,Vendor $v,?int $hours,string $instruction,?string $thirdPartyWaybill=null,?string $priority=null):void
 {
     DB::transaction(function () use ($c,$u,$v,$hours,$instruction,$thirdPartyWaybill,$priority) {
         $c=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         $v=Vendor::query()->whereKey($v->id)->lockForUpdate()->firstOrFail();
         if($u->role!=='vm'||$c->status!=='Siap Assignment'||!$c->verified_by||$c->missingInitialData()||!$c->category||!($priority??$c->priority)||!$v->active||($thirdPartyWaybill!==null&&mb_strlen(trim($thirdPartyWaybill))>100)||$c->assignments()->exists()){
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
         Assignment::create(['complaint_id'=>$c->id,'vendor_id'=>$v->id,'assigned_by'=>$u->id,'third_party_waybill'=>$thirdPartyWaybill,'instruction'=>$instruction,'assigned_at'=>$assignedAt,'deadline'=>$deadline,'sla_hours'=>$hours]);
         $c->update(['vendor_id'=>$v->id,'priority'=>$priority,'third_party_waybill'=>$thirdPartyWaybill,'sla_deadline'=>$deadline,'sla_status'=>$hours !== null ? 'On Track' : null,'handling_instruction'=>$instruction]);
         $assignmentMessage=$c->ticket_no.' ditugaskan kepada '.$v->name.'. Dikirim: '.$assignedAt->format('d/m/Y H:i').'.';
         $this->transition($c,'Dalam Penanganan',$u,'Assignment ke '.$v->name.'.');
         $c->setRoleStatus('cs','Dalam Penanganan',$u);
         $c->setRoleStatus('vm','Menunggu Penanganan',$u);
         $c->setRoleStatus('3pl','Baru',$u);
         User::where('role','3pl')->where('active',true)->where('vendor_id',$v->id)->each(fn($x)=>$x->notify(new ComplaintNotification('Assignment baru',$assignmentMessage,$c->id)));
         if($c->creator()->where('role','cs')->exists())$c->creator()->firstOrFail()->notify(new ComplaintNotification('Complaint di-assign ke 3PL',$assignmentMessage,$c->id));
     });
 }
 public function accept(Complaint $c,User $u):void
 {
     DB::transaction(function () use ($c,$u) {
         $locked=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         if($u->role!=='3pl'||$u->vendor_id===null||(int)$u->vendor_id!==(int)$locked->vendor_id||!$locked->assignments()->where('vendor_id',$u->vendor_id)->exists()||$locked->status!=='Dalam Penanganan'||$locked->accepted_at){
             throw ValidationException::withMessages(['status'=>'Complaint tidak dapat diterima. Periksa assignment atau muat ulang halaman.']);
         }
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
         if($u->role!=='3pl'||$u->vendor_id===null||(int)$locked->vendor_id!==(int)$u->vendor_id||!(($locked->source==='3PL'&&(int)$locked->created_by===(int)$u->id)||$locked->assignments()->where('vendor_id',$u->vendor_id)->exists()))throw ValidationException::withMessages(['status'=>'Tiket ini bukan bagian dari assignment vendor Anda.']);
         if(!in_array($locked->status,['New','Dalam Penanganan','Perlu Revisi','Revisi Penanganan'],true)||!in_array($locked->threepl_status,['New','Baru','Baru Ditugaskan','Tugas Diterima','Menunggu Penanganan','Sedang Ditangani','Perlu Revisi','Perlu Perbaikan',null],true))throw ValidationException::withMessages(['status'=>'Tiket tidak dapat diperbarui pada status saat ini.']);
         if(!$isDraft&&!$locked->accepted_at){
             if($locked->status==='New')$this->transition($locked,'Dalam Penanganan',$u,'3PL mulai menangani tiket inputannya.');
             $locked->update(['accepted_at'=>now(),'accepted_by'=>$u->id]);
             $locked->setRoleStatus('vm','Dalam Penanganan',$u);
             $locked->setRoleStatus('cs','Dalam Penanganan',$u);
             ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'action'=>'accepted','details'=>'Complaint mulai ditangani saat progres pertama disimpan.']);
             $assignment=$locked->assignments()->where('vendor_id',$u->vendor_id)->latest('assigned_at')->first();
             $reviewer=$assignment?User::query()->where('role','vm')->where('active',true)->find($assignment->assigned_by):null;
             if($reviewer)DB::afterCommit(fn()=> $reviewer->notify(new ComplaintNotification('3PL mulai menangani',$locked->ticket_no.' mulai ditangani oleh '.$u->name.'.',$locked->id)));
         }
         if(!$isDraft&&!in_array($locked->threepl_status,['Sedang Ditangani','Perlu Revisi','Perlu Perbaikan'],true))$locked->setRoleStatus('3pl','Sedang Ditangani',$u);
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
         if($reviewer)DB::afterCommit(fn()=> $reviewer->notify(new ComplaintNotification('Update penanganan 3PL',$c->ticket_no.' menerima push penanganan baru dari '.$u->name.'.',$c->id)));
     }
 }
 public function updateThreeplProgress(Complaint $c,User $u,string $nextStatus,string $reason=''):void
 {
     if($u->role!=='3pl'||$nextStatus!=='Sedang Ditangani')throw ValidationException::withMessages(['status'=>'Status 3PL hanya dapat diubah menjadi Dalam Penanganan.']);
     DB::transaction(function()use($c,$u,$nextStatus,$reason){
         $locked=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         if((int)$locked->vendor_id!==(int)$u->vendor_id||!$locked->assignments()->where('vendor_id',$u->vendor_id)->exists()||!in_array($locked->status,['Dalam Penanganan','Perlu Revisi','Revisi Penanganan'],true)||!$locked->accepted_at)throw ValidationException::withMessages(['status'=>'Tugas harus diterima dan masih aktif untuk mengubah status penanganan.']);
         $current=$locked->threepl_status?:'Tugas Diterima';
         $allowed=match($current){'Baru','Baru Ditugaskan','Tugas Diterima','Menunggu Penanganan','Perlu Revisi','Perlu Perbaikan'=>['Sedang Ditangani'],default=>[]};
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
         if(
             $u->role!=='3pl'
             ||$u->vendor_id===null
             ||(int)$u->vendor_id!==(int)$locked->vendor_id
             ||!(($locked->source==='3PL'&&(int)$locked->created_by===(int)$u->id)||$locked->assignments()->where('vendor_id',$u->vendor_id)->exists())
             ||!in_array($locked->status,['New','Dalam Penanganan','Perlu Revisi','Revisi Penanganan'],true)
         ){
             throw ValidationException::withMessages(['status'=>'Penanganan tidak dapat diajukan. Tiket mungkin sudah berubah atau bukan milik vendor Anda.']);
         }
         if(!$locked->accepted_at)$locked->update(['accepted_at'=>now(),'accepted_by'=>$u->id]);
         if($locked->status==='New')$this->transition($locked,'Dalam Penanganan',$u,'3PL mengirim penanganan pertama.');
         if(!in_array($locked->threepl_status,['Baru','Baru Ditugaskan','Tugas Diterima','Menunggu Penanganan','Sedang Ditangani','Perlu Revisi','Perlu Perbaikan'],true))throw ValidationException::withMessages(['status'=>'Tiket tidak dapat dikirim pada status saat ini.']);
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
     if($reviewer)DB::afterCommit(fn()=> $reviewer->notify(new ComplaintNotification($notificationTitle,$notificationBody,$c->id)));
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
         if(!in_array($locked->status,['Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup'],true))throw ValidationException::withMessages(['status'=>'Tiket tidak dapat ditindaklanjuti karena statusnya sudah berubah atau ditutup.']);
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

 public function reopen(Complaint $c,User $u,string $reason):void
 {
     if($u->role!=='vm')throw ValidationException::withMessages(['status'=>'Hanya VM yang dapat membuka kembali complaint.']);
     if(blank($reason))throw ValidationException::withMessages(['reopen_reason'=>'Alasan membuka kembali tiket wajib diisi.']);

     DB::transaction(function()use($c,$u,$reason){
         $locked=Complaint::query()->lockForUpdate()->findOrFail($c->id);
         if($locked->status!=='Closed'||!$locked->closure()->exists())throw ValidationException::withMessages(['status'=>'Hanya tiket Closed yang memiliki riwayat Final Close yang dapat dibuka kembali.']);
         $vendor=Vendor::query()->whereKey($locked->vendor_id)->where('active',true)->first();
         if(!$vendor)throw ValidationException::withMessages(['vendor_id'=>'Vendor tiket tidak aktif. Aktifkan vendor sebelum membuka kembali tiket.']);
         $sla=SlaConfiguration::query()->where('priority',$locked->priority)->where('active',true)->where('hours','>',0)->first();
         if(!$sla)throw ValidationException::withMessages(['priority'=>'Konfigurasi SLA aktif untuk prioritas tiket ini tidak tersedia.']);

         $now=now();
         $thirdPartyWaybill=$locked->third_party_waybill ?: $locked->assignments()->orderByDesc('assigned_at')->orderByDesc('id')->value('third_party_waybill');
         Assignment::create([
             'complaint_id'=>$locked->id,
             'vendor_id'=>$vendor->id,
             'assigned_by'=>$u->id,
             'third_party_waybill'=>$thirdPartyWaybill,
             'instruction'=>'Tiket dibuka kembali. Tindak lanjuti alasan: '.$reason,
             'assigned_at'=>$now,
             'deadline'=>$now->copy()->addHours((int)$sla->hours),
             'sla_hours'=>(int)$sla->hours,
         ]);
         $locked->update([
             'closed_at'=>null,
             'sla_deadline'=>$now->copy()->addHours((int)$sla->hours),
             'sla_status'=>'On Track',
             'accepted_at'=>null,
             'accepted_by'=>null,
             'follow_up_required'=>false,
         ]);
         Revision::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'type'=>'handling','reason'=>$reason,'fields'=>'Reopen setelah Final Close','status'=>'Open']);
         $this->transition($locked,'Dalam Penanganan',$u,'Tiket dibuka kembali setelah Final Close: '.$reason);
         $locked->setRoleStatus('vm','Menunggu Penanganan',$u,$reason);
         $locked->setRoleStatus('3pl','Baru',$u,$reason);
         $locked->setRoleStatus('cs','Dalam Penanganan',$u,$reason);
         ActivityLog::create(['complaint_id'=>$locked->id,'user_id'=>$u->id,'action'=>'complaint_reopened','details'=>'Tiket dibuka kembali oleh VM. Alasan: '.$reason]);

         User::query()->where('role','3pl')->where('vendor_id',$vendor->id)->where('active',true)->each(fn($user)=>$user->notify(new ComplaintNotification('Complaint dibuka kembali',$locked->ticket_no.' perlu ditangani kembali. Alasan: '.$reason,$locked->id)));
         if($locked->creator()->where('role','cs')->exists())$locked->creator()->firstOrFail()->notify(new ComplaintNotification('Complaint dibuka kembali',$locked->ticket_no.' dibuka kembali untuk penanganan. Alasan: '.$reason,$locked->id));
     });
 }
}
