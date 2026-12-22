<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceReportComment extends Model
{
    protected $fillable = ['user_id', 'body'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function report()
    {
        return $this->belongsTo(MaintenanceReport::class, 'report_id');
    }
}
