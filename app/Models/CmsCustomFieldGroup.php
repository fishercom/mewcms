<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CmsCustomFieldGroup extends Model
{
    protected $table = 'cms_custom_field_groups';

    protected $fillable = ['name', 'layout', 'default', 'active'];
}
