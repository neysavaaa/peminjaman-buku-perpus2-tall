<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;

class Loan extends Model
{
    public const STATUSES = ['menunggu', 'dipinjam', 'dikembalikan', 'dibatalkan'];

    // Denda per hari keterlambatan (Rp). Ubah sesuai kebutuhan.
    public const DENDA_PER_HARI = 1000;

    protected $fillable = [
        'kode', 'user_id', 'book_id', 'petugas_id',
        'tanggal_pinjam', 'tanggal_kembali', 'tanggal_dikembalikan',
        'total_denda', 'keterangan', 'status',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_pinjam' => 'date',
            'tanggal_kembali' => 'date',
            'tanggal_dikembalikan' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->useLogName('category');
    }



    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }
}
