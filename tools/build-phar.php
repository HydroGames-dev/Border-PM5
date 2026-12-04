<?php

/**
 * Builds Border-PM5.phar, the file to put in a server's plugins folder.
 *
 * Usage: php -d phar.readonly=0 tools/build-phar.php [output path]
 */

declare(strict_types=1);

if(ini_get("phar.readonly") === "1"){
	fwrite(STDERR, "Run this with: php -d phar.readonly=0 " . $argv[0] . "\n");
	exit(1);
}

$root = dirname(__DIR__);
$output = $argv[1] ?? $root . "/Border-PM5.phar";
if(file_exists($output)){
	unlink($output);
}

$files = [$root . "/plugin.yml" => "plugin.yml", $root . "/LICENSE" => "LICENSE"];
foreach(["src", "resources"] as $folder){
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . "/" . $folder, FilesystemIterator::SKIP_DOTS));
	foreach($iterator as $file){
		/** @var SplFileInfo $file */
		$files[$file->getPathname()] = str_replace("\\", "/", substr($file->getPathname(), strlen($root) + 1));
	}
}
ksort($files);

$phar = new Phar($output);
$phar->startBuffering();
$phar->setStub("<?php __HALT_COMPILER();");
$phar->setSignatureAlgorithm(Phar::SHA256);
foreach($files as $path => $name){
	$phar->addFile($path, $name);
}
$phar->compressFiles(Phar::GZ);
$phar->stopBuffering();

echo "Built $output (" . count($files) . " files, " . round(filesize($output) / 1024) . " KiB)\n";
