<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class PlatformUserRole extends Pivot
{
    protected $table = 'platform_user_roles';

    protected $guarded = [];

    public $timestamps = false;
}
