<?php

namespace App\Services;

class OpenCVMatcher
{
    public function match(string $inputImage, array $candidates): ?array
    {
        $command = sprintf(
            'python %s %s %s',
            escapeshellarg(base_path('opencv_match.py')),
            escapeshellarg($inputImage),
            escapeshellarg(json_encode($candidates))
        );

        $output = shell_exec($command);

        return $output ? json_decode($output, true) : null;
    }
}
