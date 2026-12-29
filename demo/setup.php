<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

chdir(__DIR__);
umask(0077);
foreach (['bootstrap/cache', 'storage/framework/views', 'storage/framework/cache/data', 'database'] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
}
if (file_exists('database/demo.sqlite')) {
    fwrite(STDERR, "A demo database already exists. Leaving it unchanged.\n");
    exit(1);
}
file_put_contents('database/key', 'base64:'.base64_encode(random_bytes(32)));
touch('database/demo.sqlite');
$app = require 'bootstrap/app.php';
$app->instance('request', Request::create('/'));
$app->make(Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $failure) {
    fwrite(STDERR, $failure.PHP_EOL);
    exit(1);
});
Schema::create('users', function ($table) {
    $table->id();
    $table->string('name');
    $table->string('email')->unique();
    $table->string('password');
    $table->string('role');
    $table->timestamps();
});
Schema::create('notes', function ($table) {
    $table->id();
    $table->foreignId('author_id')->constrained('users');
    $table->string('title');
    $table->text('body');
    $table->timestamps();
});
(require 'vendor/laravel/sanctum/database/migrations/2019_12_14_000001_create_personal_access_tokens_table.php')->up();
foreach (['contributor' => 'Ada', 'editor' => 'Leo'] as $role => $name) {
    DB::table('users')->insert(['name' => $name, 'email' => "$role@example.test", 'role' => $role,
        'password' => Hash::make('field-notes')]);
}
foreach ([
    [1, 'Along the salt marsh', 'A little egret followed the falling tide. Small fish gathered where the creek narrowed.'],
    [2, 'The first swifts', 'Three swifts circled above the water tower just before the rain.'],
    [1, 'Orchids on the ridge', 'The chalk bank is in flower. I counted seven bee orchids on the south side of the path.'],
    [2, 'Low tide at the jetty', 'A line of bladderwrack marks the edge of last night’s tide.'],
] as [$author, $title, $body]) {
    DB::table('notes')->insert(['author_id' => $author, 'title' => $title, 'body' => $body,
        'created_at' => now(), 'updated_at' => now()]);
}
echo "Demo ready. Use only on localhost with these sample accounts.\n";
