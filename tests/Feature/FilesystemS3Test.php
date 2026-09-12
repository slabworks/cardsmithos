<?php

use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter as FlysystemAwsS3Adapter;

test('the s3 disk resolves with the flysystem aws adapter', function () {
    config()->set('filesystems.disks.s3', [
        'driver' => 's3',
        'key' => 'testing-key',
        'secret' => 'testing-secret',
        'region' => 'us-east-1',
        'bucket' => 'testing-bucket',
        'throw' => false,
        'report' => false,
    ]);

    Storage::forgetDisk('s3');

    $disk = Storage::disk('s3');

    expect($disk)->toBeInstanceOf(AwsS3V3Adapter::class);
    expect($disk->getAdapter())->toBeInstanceOf(FlysystemAwsS3Adapter::class);
});
