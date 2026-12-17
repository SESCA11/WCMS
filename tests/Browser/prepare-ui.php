<?php
// Isolated, disposable browser fixtures. Never reads or writes the configured application DB.
$root = dirname(__DIR__, 2);
$database = tempnam(sys_get_temp_dir(), 'wcms-ui-');
foreach (['APP_ENV'=>'testing', 'DB_CONNECTION'=>'sqlite', 'DB_DATABASE'=>$database, 'SESSION_DRIVER'=>'file', 'CACHE_STORE'=>'array', 'MAIL_MAILER'=>'array', 'QUEUE_CONNECTION'=>'sync', 'APP_URL'=>'http://127.0.0.1:8098'] as $key=>$value) {
    putenv($key.'='.$value); $_ENV[$key]=$value; $_SERVER[$key]=$value;
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $database) throw new RuntimeException('Refusing non-isolated database.');
Illuminate\Support\Facades\Artisan::call('migrate', ['--force'=>true]);
Illuminate\Support\Facades\Artisan::call('db:seed', ['--force'=>true]);
$cs = App\Models\User::where('role','cs')->firstOrFail();
$vm = App\Models\User::where('role','vm')->firstOrFail();
$pl = App\Models\User::where('role','3pl')->firstOrFail();
$vendor = $pl->vendor;
$cs->update(['name'=>'Aditya Pratama']);
$vm->update(['name'=>'Nadia Putri']);
$pl->update(['name'=>'Rizky Saputra']);
$ids=[];
foreach (['New','Menunggu Verifikasi','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Closed','Menunggu Follow-up Customer'] as $i=>$status) {
    $c=App\Models\Complaint::create([
        'ticket_no'=>'WCM-UI-'.str_pad((string)($i+1),5,'0',STR_PAD_LEFT), 'waybill_no'=>'12345678900'.($i+1), 'third_party_waybill'=>'IDX9876543210'.($i+1),
        'agent_name'=>'Agen Wahana Bekasi', 'agent_id'=>'AG-BKS-0192', 'agent_city'=>'Bekasi', 'origin_city'=>'Bekasi', 'destination'=>'Semarang', 'pic'=>'Dewi Anggraini', 'office_code'=>'SMG-01', 'waybill_date'=>now()->subDays(3), 'last_status'=>'Dalam pengiriman',
        'category'=>['Damage','Fake POD','Push Delivery','Stuck','Loss / Hilang','Push Return','Damage'][$i],
        'description'=>'Pelanggan meminta pengecekan paket dan konfirmasi status pengiriman terbaru.', 'source'=>'CS','created_by'=>$cs->id,'recommended_vendor_id'=>$vendor->id,
        'status'=>$status, 'priority'=>'High', 'vendor_id'=>$i>=2?$vendor->id:null,
        'sla_deadline'=>$i>=2?now()->addHours(3):null, 'verified_by'=>$i>=2?$vm->id:null,
        'threepl_status'=>$i===2?'Baru':($i===5?'Closed':null), 'closed_at'=>$status==='Closed'?now():null,
    ]);
    if($i>=2) $c->assignments()->create(['vendor_id'=>$vendor->id,'assigned_by'=>$vm->id,'third_party_waybill'=>$c->third_party_waybill,'instruction'=>'Periksa bukti pengiriman dan tindak lanjuti keluhan.','assigned_at'=>now()->subHours(2),'deadline'=>now()->addHours(3)]);
    $c->histories()->create(['user_id'=>$cs->id,'to_status'=>$status,'note'=>'Data uji tampilan.']);
    $c->activities()->create(['user_id'=>$cs->id,'action'=>'complaint_created','details'=>'Tiket dibuat untuk pengecekan pengiriman.']);
    if($status==='Closed') $c->closures()->create(['closed_by'=>$vm->id,'evaluation'=>'Penanganan selesai.','closing_note'=>'Pelanggan menerima konfirmasi.','closed_at'=>now()]);
    $ids[$status]=$c->id;
}
foreach([$cs,$vm,$pl] as $u) $u->notify(new App\Notifications\ComplaintNotification('Pembaruan complaint','Tiket memerlukan tindak lanjut tim Anda.',$ids['Dalam Penanganan']));
if (getenv('WCMS_UI_EXTRA_TASKS') === '1') {
    $sample=App\Models\Complaint::findOrFail($ids['Dalam Penanganan']);
    for($i=1;$i<=6;$i++) {
        $ticket=$sample->replicate();
        $ticket->ticket_no='WCM-UI-TASK-'.str_pad((string)$i,3,'0',STR_PAD_LEFT);
        $ticket->waybill_no='000012345678901234'.$i;
        $ticket->third_party_waybill='IDX987654321098765432'.$i;
        $ticket->priority=['Low','Medium','High','Critical'][$i%4];
        $ticket->save();
        $ticket->assignments()->create(['vendor_id'=>$vendor->id,'assigned_by'=>$vm->id,'instruction'=>'Data uji daftar complaint.','assigned_at'=>now(),'deadline'=>now()->addDay()]);
    }
}
echo json_encode(['database'=>$database,'ids'=>$ids], JSON_UNESCAPED_SLASHES).PHP_EOL;
