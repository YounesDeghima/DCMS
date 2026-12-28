<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClinicalNote extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    public function dentist() { return $this->belongsTo(Dentist::class); }
    public function appointment() { return $this->belongsTo(Appointment::class); }
}
