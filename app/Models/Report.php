<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    protected $fillable = ['user_id', 'reason', 'resolved_at'];

    protected $casts = ['resolved_at' => 'datetime'];
}
