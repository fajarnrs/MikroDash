<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class Router extends Model {
  protected $fillable = ['hostname','host','username','password_enc','ros_api_port','ros_use_tls','status','last_ping_at'];
  
  // Enable manual ID assignment while keeping auto-increment as fallback
  public $incrementing = true;
  protected $keyType = 'int';
  
  protected $casts = [
    'ros_use_tls'=>'boolean',
    'last_ping_at'=>'datetime'
  ];
  protected $hidden = ['password_enc'];
  
  // Handle binary password_enc field from PostgreSQL bytea
  public function getPasswordEncAttribute($value) {
    if (is_resource($value)) {
      $content = stream_get_contents($value);
      // Reset stream position for future reads
      if (is_resource($value)) {
        rewind($value);
      }
      return $content;
    }
    return $value;
  }
  
  public function isUp(): bool
  {
    return $this->status === 'UP';
  }
  
  public function getNameAttribute()
  {
    return $this->hostname ?: $this->host;
  }
  
  public function trafficData()
  {
    return $this->hasMany(TrafficData::class);
  }
  
  public function hasTrafficData()
  {
    return $this->trafficData()->exists();
  }

  /**
   * Boot the model and add event listeners
   */
  protected static function boot()
  {
    parent::boot();

    // Auto-assign smallest available ID when creating
    static::creating(function ($router) {
      if (!$router->id) {
        $router->id = static::getNextAvailableId();
      }
    });

    // Auto-remove router from backup schedules when deleted
    static::deleted(function ($router) {
      static::removeFromBackupSchedules($router->id);
    });
  }

  /**
   * Get the next available ID (fills gaps automatically)
   */
  public static function getNextAvailableId(): int
  {
    $existingIds = static::pluck('id')->toArray();
    
    // Find the smallest missing ID starting from 1
    $nextId = 1;
    while (in_array($nextId, $existingIds)) {
      $nextId++;
    }
    
    return $nextId;
  }

  /**
   * Remove router from backup schedules
   */
  protected static function removeFromBackupSchedules($routerId)
  {
    $schedules = BackupSchedule::all();
    
    foreach ($schedules as $schedule) {
      $routerIds = $schedule->router_ids ?? [];
      
      if (in_array($routerId, $routerIds)) {
        // Remove the router ID from the schedule
        $updatedRouterIds = array_diff($routerIds, [$routerId]);
        
        $schedule->update([
          'router_ids' => array_values($updatedRouterIds)
        ]);
        
        Log::info("Auto-removed deleted router from backup schedule", [
          'router_id' => $routerId,
          'schedule_id' => $schedule->id,
          'schedule_name' => $schedule->name,
          'remaining_router_ids' => array_values($updatedRouterIds)
        ]);
      }
    }
  }
}
