<?php

namespace App\Models;
use Spatie\Activitylog\Models\Activity as BaseActivity;
// use Illuminate\Database\Eloquent\Model;

    class Activity extends BaseActivity
{
    protected $table = 'my_custom_activity_log';

    protected $connection = 'my_custom_connection';
}

