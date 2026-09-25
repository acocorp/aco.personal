<?php

/**
 * Every string passed to __() in the app must have a pt_BR translation,
 * so no English leaks into the interface.
 */
it('translates every interface string to Brazilian Portuguese', function () {
    $translations = json_decode(file_get_contents(lang_path('pt_BR.json')), true);

    $files = collect([app_path(), resource_path('views')])
        ->flatMap(fn (string $dir) => iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS))))
        ->filter(fn (SplFileInfo $file) => $file->getExtension() === 'php');

    $missing = $files
        ->flatMap(function (SplFileInfo $file) {
            preg_match_all('/(?:__|trans_choice)\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1/', file_get_contents($file->getPathname()), $matches);

            return array_map(fn (string $key) => str_replace("\\'", "'", $key), $matches[2]);
        })
        ->unique()
        ->reject(fn (string $key) => array_key_exists($key, $translations) || preg_match('/^[a-z_]+(\.[a-z_]+)+$/', $key))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});
