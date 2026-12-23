<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Share pending WFH count to admin sidebar (cached 30s for performance)
        View::composer('layouts.admin.sidebar', function ($view) {
            $pending = cache()->remember('pending_wfh_count', 30, function () {
                try {
                    return DB::table('wfhs')->whereIn('status', ['pending_atasan','pending_admin'])->count();
                } catch (\Exception $e) {
                    return 0;
                }
            });
            $pendingAdmin = cache()->remember('pending_wfh_admin_count', 30, function () {
                try {
                    return DB::table('wfhs')->where('status', 'pending_admin')->count();
                } catch (\Exception $e) {
                    return 0;
                }
            });
            $pendingLaporanAdmin = cache()->remember('pending_laporan_admin_count', 30, function () {
                try {
                    return DB::table('wfhs')->where('laporan_status', 'pending_admin')->count();
                } catch (\Exception $e) {
                    return 0;
                }
            });
            $view->with('pendingWfhCount', $pending);
            $view->with('pendingWfhAdminCount', $pendingAdmin);
            $view->with('pendingLaporanAdminCount', $pendingLaporanAdmin);

            $pendingLembur = cache()->remember('pending_lembur_count', 30, function () {
                try {
                    return DB::table('lemburs')->whereIn('status', ['pending_atasan','pending_admin'])->count();
                } catch (\Exception $e) {
                    return 0;
                }
            });
            $pendingLemburAdmin = cache()->remember('pending_lembur_admin_count', 30, function () {
                try {
                    return DB::table('lemburs')->where('status', 'pending_admin')->count();
                } catch (\Exception $e) {
                    return 0;
                }
            });
            $pendingLaporanLemburAdmin = cache()->remember('pending_laporan_lembur_admin_count', 30, function () {
                try {
                    return DB::table('lemburs')->where('laporan_status', 'pending_admin')->count();
                } catch (\Exception $e) {
                    return 0;
                }
            });
            $view->with('pendingLemburCount', $pendingLembur);
            $view->with('pendingLemburAdminCount', $pendingLemburAdmin);
            $view->with('pendingLaporanLemburAdminCount', $pendingLaporanLemburAdmin);

            $pendingIzinAdmin = cache()->remember('pending_izin_admin_count', 30, function () {
                try {
                    return DB::table('izins')->where('status', 'pending_admin')->count();
                } catch (\Exception $e) {
                    return 0;
                }
            });
            $view->with('pendingIzinAdminCount', $pendingIzinAdmin);

            $pendingCutiAdmin = cache()->remember('pending_cuti_admin_count', 30, function () {
                try {
                    return DB::table('cutis')->where('status', 'pending_admin')->count();
                } catch (\Exception $e) {
                    return 0;
                }
            });
            $view->with('pendingCutiAdminCount', $pendingCutiAdmin);
        });

        View::composer('layouts.admin.tabler', function ($view) {
            try {
                $cnt = DB::table('wfhs')->whereIn('status', ['pending_atasan','pending_admin'])->count();
                $view->with('pendingWfhCount', $cnt);
            } catch (\Exception $e) {
                $view->with('pendingWfhCount', 0);
            }
        });
    }
}
