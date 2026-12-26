<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\{Role,User};
use App\Services\Mind2\TarannomDemoProvisioner;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class FreshInstallProvisioner
{
    /** Run only after migrations of an empty database. No bundled passwords. */
    public function provision(string $name,string $phone,string $temporaryPassword,?string $demoPassword): array
    {
        if (!preg_match('/^09[0-9]{9}$/D',$phone)||strlen($temporaryPassword)<8||strlen($temporaryPassword)>72
            ||trim($name)===''||mb_strlen($name)>100||($demoPassword!==null&&(strlen($demoPassword)<12||strlen($demoPassword)>72||hash_equals($temporaryPassword,$demoPassword)))) {
            throw new RuntimeException('Invalid installation credentials');
        }
        if ($demoPassword!==null && preg_match('/^0912000000[0-7]$/D',$phone)) throw new RuntimeException('Admin phone overlaps demo accounts');
        return DB::transaction(function () use ($name,$phone,$temporaryPassword,$demoPassword) {
            if (User::withTrashed()->exists()) throw new RuntimeException('Initial account creation requires an empty users table');
            $role=Role::where('slug','super_admin')->where('is_active',true)->firstOrFail();
            $admin=User::create([
                'first_name'=>$name,'last_name'=>'','name'=>$name,'phone'=>$phone,
                'password'=>$temporaryPassword,'role'=>'super_admin','role_id'=>$role->id,
                'is_active'=>true,'status'=>'active','password_changed_at'=>now(),
                'must_change_password'=>true,
            ]);
            $admin->roleAssignments()->create(['role_id'=>$role->id,'centre_id'=>null]);
            $site=$demoPassword!==null ? app(TarannomDemoProvisioner::class)->provision($admin,$demoPassword) : null;
            return ['admin'=>$admin,'site'=>$site];
        });
    }
}
