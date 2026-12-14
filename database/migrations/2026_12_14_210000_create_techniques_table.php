<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('techniques', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 60);
            $table->text('description');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        $now = now();

        DB::table('techniques')->insert(array_map(fn (array $technique, int $position) => [
            ...$technique,
            'position' => $position,
            'created_at' => $now,
            'updated_at' => $now,
        ], [
            ['slug' => 'drop-set', 'name' => 'Drop-set', 'description' => 'Ao chegar na falha, tire de 20 a 30% da carga e continue sem descanso. Repita a redução quantas vezes o personal indicar.'],
            ['slug' => 'rest-pause', 'name' => 'Rest-pause', 'description' => 'Vá até perto da falha, descanse de 10 a 20 segundos e continue com a mesma carga por mais algumas repetições.'],
            ['slug' => 'piramide', 'name' => 'Pirâmide', 'description' => 'A carga muda a cada série e as repetições acompanham: sobe o peso e caem as repetições (crescente), ou o contrário (decrescente).'],
            ['slug' => 'isometria', 'name' => 'Isometria', 'description' => 'Segure a posição parado, sem mover a articulação, pelo tempo indicado. Ex.: prancha, cadeirinha na parede.'],
            ['slug' => 'cluster', 'name' => 'Cluster', 'description' => 'Divida a série em blocos curtos de repetições, com pausas de 10 a 30 segundos entre eles, mantendo a carga alta.'],
            ['slug' => 'excentrica', 'name' => 'Excêntrica', 'description' => 'Faça a descida devagar e controlada, em 3 a 5 segundos, mais lenta que a subida.'],
        ], range(1, 6)));
    }

    public function down(): void
    {
        Schema::dropIfExists('techniques');
    }
};
