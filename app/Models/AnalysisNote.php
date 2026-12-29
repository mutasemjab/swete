<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalysisNote extends Model
{
    protected $fillable = ['number', 'title', 'active'];

    protected $casts = ['active' => 'boolean'];
}
