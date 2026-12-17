<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Vendor extends Model
{
    protected $fillable = ['name', 'code', 'logo_path', 'active'];

    protected $casts = ['active' => 'boolean'];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function complaints()
    {
        return $this->hasMany(Complaint::class);
    }

    public function reportedComplaints()
    {
        return $this->hasMany(Complaint::class, 'reporting_vendor_id');
    }

    public function threeplComplaintDetails()
    {
        return $this->hasMany(ThreeplComplaint::class);
    }

    public function recommendedComplaints()
    {
        return $this->hasMany(Complaint::class, 'recommended_vendor_id');
    }

    public function logoUrl(): ?string
    {
        if (blank($this->logo_path) || ! Storage::disk('public')->exists($this->logo_path)) {
            return null;
        }

        // A root-relative URL keeps the active scheme, host, and port, avoiding
        // APP_URL sending the browser to a different Laragon site/port.
        return '/storage/'.ltrim($this->logo_path, '/');
    }
}
