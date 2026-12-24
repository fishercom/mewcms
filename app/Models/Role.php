<?php

namespace App\Models;

use App\Models\Concerns\LogsAdminActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use HasFactory;
    use LogsAdminActivity;

    protected $table = 'roles';

    protected $fillable = ['name', 'active', 'sa', 'all_sites', 'require_two_factor', 'password_max_age_days'];

    protected $casts = [
        'active' => 'boolean',
        'sa' => 'boolean',
        'all_sites' => 'boolean',
        'require_two_factor' => 'boolean',
        'password_max_age_days' => 'integer',
    ];

    public function permissions()
    {
        return $this->hasMany(AdmPermission::class, 'role_id');
    }

    /**
     * The sites a role that is not allowed on every site may work on.
     */
    public function sites()
    {
        return $this->belongsToMany(CmsSite::class, 'role_sites', 'role_id', 'site_id');
    }

    /**
     * The ids of the sites this role is limited to, or null when it may work on every
     * site (super administrators, and roles with "all sites", also the ones created later).
     *
     * @return list<int>|null
     */
    public function allowedSiteIds(): ?array
    {
        if ($this->sa || $this->all_sites !== false) {
            return null;
        }

        return $this->sites()->pluck('cms_sites.id')->map(fn ($id): int => (int) $id)->all();
    }

    public function adminActivityModule(): string
    {
        return 'roles';
    }
}
