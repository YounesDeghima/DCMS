<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ToothRecord extends Model
{
    use SoftDeletes;

    public const CONDITIONS = [
        'healthy' => 'Healthy', 'cavity' => 'Cavity', 'filled' => 'Filling', 'crown' => 'Crown',
        'root_canal' => 'Root canal', 'fractured' => 'Fractured', 'implant' => 'Implant', 'missing' => 'Removed / missing',
    ];

    protected $fillable = ['patient_id', 'dentist_id', 'tooth', 'condition', 'note'];

    public function dentist()
    {
        return $this->belongsTo(Dentist::class);
    }
}
