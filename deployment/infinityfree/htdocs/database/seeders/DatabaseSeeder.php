<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        foreach ([['name'=>'IDX','code'=>'IDX'],['name'=>'J&T','code'=>'JNT'],['name'=>'LEX','code'=>'LEX'],['name'=>'SAB','code'=>'SAB'],['name'=>'SAPX','code'=>'SAPX'],['name'=>'SiCepat','code'=>'SICEPAT']] as $vendorData) {
            \App\Models\Vendor::updateOrCreate(['code'=>$vendorData['code']],$vendorData+['active'=>true]);
        }
        $vendor=\App\Models\Vendor::where('code','IDX')->firstOrFail();
        \App\Models\User::updateOrCreate(['email'=>'vm@wcms.test'],['name'=>'VM Admin','password'=>'test123','role'=>'vm','active'=>true,'vendor_id'=>null]);
        \App\Models\User::updateOrCreate(['email'=>'cs@wcms.test'],['name'=>'CS User','password'=>'test123','role'=>'cs','active'=>true,'vendor_id'=>null]);
        \App\Models\User::updateOrCreate(['email'=>'3pl@wcms.test'],['name'=>'3PL IDX','password'=>'test123','role'=>'3pl','active'=>true,'vendor_id'=>$vendor->id]);
        foreach([['name'=>'Partial Lost','default_sla_hours'=>24],['name'=>'Lost Seluruhnya','default_sla_hours'=>12],['name'=>'Fake POD','default_sla_hours'=>24],['name'=>'Kurir Bermasalah','default_sla_hours'=>12],['name'=>'Revisi Alamat','default_sla_hours'=>24],['name'=>'Stuck','default_sla_hours'=>12],['name'=>'Push Delivery','default_sla_hours'=>8],['name'=>'Damage','default_sla_hours'=>24]] as $category) \App\Models\Category::create($category);
        foreach(\App\Models\SlaConfiguration::HOURS_BY_PRIORITY as $priority=>$hours) \App\Models\SlaConfiguration::updateOrCreate(['priority'=>$priority],['hours'=>$hours,'warning_hours'=>4,'active'=>true]);

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}
