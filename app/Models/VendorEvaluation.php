<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VendorEvaluation extends Model
{
    use HasFactory;

    protected $fillable = [
        'vendor_id',
        'month',
        'year',
        'delivery_score',
        'quality_score',
        'quantity_score',
        'complain_score',
        'incoming_material_score',
        'safety_environment_score',
        'total_score',
        'category',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'delivery_score' => 'float',
        'quality_score' => 'float',
        'quantity_score' => 'float',
        'complain_score' => 'float',
        'incoming_material_score' => 'float',
        'safety_environment_score' => 'float',
        'total_score' => 'float',
        'month' => 'integer',
        'year' => 'integer',
    ];

    public function vendor()
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Hitung total skor (penjumlahan nilai tiap aspek) dan tentukan kategori.
     */
    public function calculateTotalAndCategory($settings = null)
    {
        if (!$settings) {
            $settings = EvaluationSetting::getSettings();
        }

        $total = $this->delivery_score
               + $this->quality_score
               + $this->quantity_score
               + $this->complain_score
               + $this->incoming_material_score
               + $this->safety_environment_score;

        $this->total_score = round($total, 2);
        $this->category = $settings->classifyScore($this->total_score);

        return $this;
    }
}
