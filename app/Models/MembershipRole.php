<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class MembershipRole extends Pivot
{
    protected $table = 'membership_roles';

    protected $guarded = [];
}
