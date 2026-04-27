Set-Location -LiteralPath $PSScriptRoot

Write-Host "Starting Video Frame Extractor from $PWD"
php -d upload_max_filesize=4096M -d post_max_size=4096M -d max_execution_time=300 -d max_input_time=300 -r "echo 'upload_max_filesize=' . ini_get('upload_max_filesize') . PHP_EOL . 'post_max_size=' . ini_get('post_max_size') . PHP_EOL;"
php -d upload_max_filesize=4096M -d post_max_size=4096M -d max_execution_time=300 -d max_input_time=300 -S localhost:8080 -t public
