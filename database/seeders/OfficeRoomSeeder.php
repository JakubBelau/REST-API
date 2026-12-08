<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OfficeRoomSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            DB::table('offices')->upsert([
                ['code' => 'GDN', 'name' => 'Gdańsk', 'timezone' => 'Europe/Warsaw'],
                ['code' => 'LON', 'name' => 'Londyn', 'timezone' => 'Europe/London'],
            ], ['code'], ['name', 'timezone']);

            $officeIds = DB::table('offices')->whereIn('code', ['GDN', 'LON'])->pluck('id', 'code');

            DB::table('rooms')->upsert([
                ['office_id' => $officeIds['GDN'], 'name' => 'Futuro'],
                ['office_id' => $officeIds['GDN'], 'name' => 'Glam'],
                ['office_id' => $officeIds['GDN'], 'name' => 'Etno'],
                ['office_id' => $officeIds['LON'], 'name' => 'Shoreditch'],
                ['office_id' => $officeIds['LON'], 'name' => 'Mayfair'],
                ['office_id' => $officeIds['LON'], 'name' => 'Camden'],
            ], ['office_id', 'name'], ['name']);
        });
    }
}
