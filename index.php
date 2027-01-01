<?php
$baseDir = __DIR__ . '/apps';
$packDir = __DIR__ . '/packs';

if (!is_dir($baseDir)) {
    mkdir($baseDir, 0755, true);
}

if (isset($_GET['pack'])) {
    $pack = $_GET['pack'];

    if (!is_string($pack) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $pack)) {
        http_response_code(400);
        die('Security Error: Invalid pack name!');
    }

    if (!is_file($packDir . '/' . $pack . '.ppapps.tar')) {
        http_response_code(404);
        die('Error: Pack not found!');
    }

    $counter = fopen($packDir . '/' . $pack . '.cnt', 'c+');
    if ($counter !== false) {
        if (flock($counter, LOCK_EX)) {
            $count = (int)stream_get_contents($counter) + 1;
            ftruncate($counter, 0);
            rewind($counter);
            fwrite($counter, (string)$count);
        }
        fclose($counter);
    }

    header('Location: packs/' . $pack . '.ppapps.tar');
    exit;
}

if (isset($_GET['cat']) && isset($_GET['download'])) {
    $dlCat = $_GET['cat'];
    $dlFile = $_GET['download'];

    if (preg_match('/^[a-zA-Z0-9_-]+$/', $dlCat) && preg_match('/^[a-zA-Z0-9_ \.-]+$/', $dlFile)) {
        $targetFilePath = $baseDir . '/' . $dlCat . '/' . $dlFile . '.ppmp';
        
        if (file_exists($targetFilePath)) {
            $cntPath = $baseDir . '/' . $dlCat . '/' . $dlFile . '.cnt';
            $count = 0;
            
            if (file_exists($cntPath)) {
                $count = (int)file_get_contents($cntPath);
            }
            
            $count++;
            file_put_contents($cntPath, $count);
            
            header("Location: apps/" . $dlCat . "/" . rawurlencode($dlFile) . ".ppmp");
            exit;
        } else {
            http_response_code(404);
            die('Hiba: A kért fájl nem található!');
        }
    } else {
        http_response_code(400);
        die('Biztonsági hiba: Érvénytelen paraméterek!');
    }
}

$categories = array_filter(glob($baseDir . '/*'), 'is_dir');
$categories = array_map('basename', $categories);

$showPacks = ($_GET['view'] ?? '') === 'packs';
$selectedCategory = $showPacks ? '' : ($_GET['cat'] ?? '');

if ($selectedCategory !== '' && !preg_match('/^[a-zA-Z0-9_-]+$/', $selectedCategory)) {
    die('Security Error: Invalid category format!');
}

if ($selectedCategory !== '' && !in_array($selectedCategory, $categories)) {
    $selectedCategory = '';
}

if (!$showPacks && $selectedCategory === '' && count($categories) > 0) {
    $selectedCategory = $categories[0];
}

$categoryInfo = '';
if ($selectedCategory !== '') {
    $categoryInfoPath = $baseDir . '/' . $selectedCategory . '.txt';
    if (file_exists($categoryInfoPath)) {
        $categoryInfo = htmlspecialchars(file_get_contents($categoryInfoPath));
    }
}

$apps = [];
if ($selectedCategory !== '') {
    $targetDir = $baseDir . '/' . $selectedCategory;
    $ppmpFiles = glob($targetDir . '/*.ppmp');

    if ($ppmpFiles !== false) {
        foreach ($ppmpFiles as $ppmpPath) {
            $baseName = pathinfo($ppmpPath, PATHINFO_FILENAME);
            $txtPath = $targetDir . '/' . $baseName . '.txt';
            $linkPath = $targetDir . '/' . $baseName . '.link';
            $cntPath = $targetDir . '/' . $baseName . '.cnt';
            
            $version = date('Y.m.d', filemtime($ppmpPath));
            
            $description = 'No description available.';
            if (file_exists($txtPath)) {
                $description = htmlspecialchars(file_get_contents($txtPath));
            }

            $videoLink = '';
            if (file_exists($linkPath)) {
                $videoLink = trim(file_get_contents($linkPath));
            }

            $downloads = 0;
            if (file_exists($cntPath)) {
                $downloads = (int)file_get_contents($cntPath);
            }

            $images = [];
            $searchPatterns = [
                $targetDir . '/' . $baseName . '.png',
                $targetDir . '/' . $baseName . '.jpg',
                $targetDir . '/' . $baseName . '_*.png',
                $targetDir . '/' . $baseName . '_*.jpg'
            ];

            foreach ($searchPatterns as $pattern) {
                $matches = glob($pattern);
                if ($matches !== false) {
                    foreach ($matches as $match) {
                        $images[] = 'apps/' . $selectedCategory . '/' . basename($match);
                    }
                }
            }
            
            $images = array_unique($images);
            sort($images);

            $apps[] = [
                'name' => $baseName,
                'file' => 'apps/' . $selectedCategory . '/' . $baseName . '.ppmp',
                'desc' => $description,
                'images' => $images,
                'videoLink' => $videoLink,
                'downloads' => $downloads,
                'version' => $version
            ];
        }
    }
}

function tarAppNames($tarPath)
{
    $names = [];
    $tar = fopen($tarPath, 'rb');
    if ($tar === false) {
        return $names;
    }
    while (strlen($header = (string)fread($tar, 512)) === 512 && $header[0] !== "\0") {
        if (preg_match('#^APPS/([a-zA-Z0-9_-]+)\.ppmp\0#', $header, $match)) {
            $names[] = $match[1];
        }
        $size = (int)octdec(trim(substr($header, 124, 12), " \0"));
        fseek($tar, (int)ceil($size / 512) * 512, SEEK_CUR);
    }
    fclose($tar);
    return $names;
}

$packs = [];
if ($showPacks) {
    $packList = is_file($packDir . '/packs.json') ? json_decode(file_get_contents($packDir . '/packs.json'), true) : [];
    $packList = is_array($packList) ? $packList : [];
    unset($packList['all']);

    if (is_file($packDir . '/all.ppapps.tar')) {
        $packList = ['all' => tarAppNames($packDir . '/all.ppapps.tar')] + $packList;
    }

    foreach ($packList as $packName => $packApps) {
        $packName = (string)$packName;
        $tarPath = $packDir . '/' . $packName . '.ppapps.tar';
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $packName) || !is_array($packApps) || !is_file($tarPath)) {
            continue;
        }

        $items = [];
        foreach ($packApps as $appName) {
            if (!is_string($appName) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $appName)) {
                continue;
            }
            $txtFiles = glob($baseDir . '/*/' . $appName . '.txt');
            $items[$appName] = empty($txtFiles) ? '' : trim(file_get_contents($txtFiles[0]));
        }

        $cntPath = $packDir . '/' . $packName . '.cnt';

        $packs[] = [
            'name' => $packName,
            'apps' => $items,
            'size' => filesize($tarPath),
            'version' => date('Y.m.d', filemtime($tarPath)),
            'downloads' => is_file($cntPath) ? (int)file_get_contents($cntPath) : 0
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PortaPack Mayhem App Repository</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .neon-green { color: #0f0; text-shadow: 0 0 5px #0f0; }
        .scrollbar-hide::-webkit-scrollbar { display: none; }
        .scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="bg-gray-900 text-gray-300 font-sans antialiased">

    <div class="max-w-6xl mx-auto px-4 py-8">
        <header class="mb-10 text-center">
            <h1 class="text-4xl font-bold text-white mb-2"><span class="neon-green">PortaPack</span> App Repo</h1>
            <p class="text-gray-400">Custom Mayhem modules & standalone applications</p>
            
            <div class="mt-6 inline-block bg-gray-800 border border-gray-700 rounded-lg p-4 shadow-lg text-left">
                <div class="flex items-center space-x-3">
                    <svg class="w-6 h-6 text-yellow-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <p class="text-sm">
                        <strong class="text-white">Installation:</strong> Download the <code class="bg-gray-900 text-green-400 px-1 rounded">.ppmp</code> file and copy it to the <code class="bg-gray-900 text-green-400 px-1 rounded">/APPS</code> folder on your PortaPack's SD card, or click <strong class="text-green-400">Upload to PP</strong> in Chrome to send it directly over USB serial.
                    </p>
                </div>
            </div>

            <div id="pp-connection-bar" class="hidden mt-4 flex items-center justify-center">
                <div class="inline-flex items-center space-x-3 bg-gray-800 border border-green-700/70 rounded-full px-4 py-1.5 text-xs shadow">
                    <span class="w-2 h-2 rounded-full bg-green-400 animate-pulse"></span>
                    <span id="pp-connection-label" class="text-green-300 font-mono">PortaPack connected</span>
                    <button type="button" onclick="disconnectPP()" class="text-gray-400 hover:text-red-400 font-semibold transition-colors">Disconnect</button>
                </div>
            </div>
        </header>

        <div class="flex flex-col md:flex-row gap-8">
            <aside class="w-full md:w-1/4">
                <h2 class="text-xl font-bold text-white mb-4 uppercase tracking-wider text-sm border-b border-gray-700 pb-2">Categories</h2>
                <nav class="flex flex-col space-y-2">
                    <?php if (empty($categories)): ?>
                        <p class="text-gray-500 italic">No categories found.</p>
                    <?php else: ?>
                        <?php foreach ($categories as $cat): ?>
                            <a href="?cat=<?= urlencode($cat) ?>" 
                               class="px-4 py-2 rounded-md transition-colors duration-200 <?php echo ($selectedCategory === $cat) ? 'bg-gray-800 border-l-4 border-green-500 text-white font-semibold' : 'hover:bg-gray-800 text-gray-400 hover:text-white'; ?>">
                                <?= htmlspecialchars($cat) ?>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </nav>

                <h2 class="text-xl font-bold text-white mt-10 mb-4 uppercase tracking-wider text-sm border-b border-gray-700 pb-2">Bundles</h2>
                <nav class="flex flex-col space-y-2">
                    <a href="?view=packs" 
                       class="px-4 py-2 rounded-md transition-colors duration-200 <?= $showPacks ? 'bg-gray-800 border-l-4 border-green-500 text-white font-semibold' : 'hover:bg-gray-800 text-gray-400 hover:text-white' ?>">
                        Packs
                    </a>
                </nav>

                <h2 class="text-xl font-bold text-white mt-10 mb-4 uppercase tracking-wider text-sm border-b border-gray-700 pb-2">Links</h2>
                <nav class="flex flex-col space-y-2">
                    <a href="https://hackrf.app" target="_blank" class="px-4 py-2 rounded-md transition-colors duration-200 hover:bg-gray-800 text-gray-400 hover:text-white flex items-center justify-between group">
                        Mayhem Hub 
                        <svg class="w-4 h-4 opacity-50 group-hover:opacity-100" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                    </a>
                    <a href="https://github.com/htotoo/porta-433" target="_blank" class="px-4 py-2 rounded-md transition-colors duration-200 hover:bg-gray-800 text-gray-400 hover:text-white flex items-center justify-between group">
                        Porta433
                        <svg class="w-4 h-4 opacity-50 group-hover:opacity-100" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                    </a>
                    <a href="https://ppsplash.creativo.hu/" target="_blank" class="px-4 py-2 rounded-md transition-colors duration-200 hover:bg-gray-800 text-gray-400 hover:text-white flex items-center justify-between group">
                        Splash screens
                        <svg class="w-4 h-4 opacity-50 group-hover:opacity-100" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                    </a>
                    <a href="https://github.com/htotoo/ppapps" target="_blank" class="px-4 py-2 rounded-md transition-colors duration-200 hover:bg-gray-800 text-gray-400 hover:text-white flex items-center justify-between group">
                        Web Source
                    <svg class="w-4 h-4 opacity-50 group-hover:opacity-100" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                    </a>
                    <a href="https://github.com/htotoo/mayhem-mdk" target="_blank" class="px-4 py-2 rounded-md transition-colors duration-200 hover:bg-gray-800 text-gray-400 hover:text-white flex items-center justify-between group">
                        Apps Source
                    <svg class="w-4 h-4 opacity-50 group-hover:opacity-100" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                    </a>
                </nav>
            </aside>

            <main class="w-full md:w-3/4">
                

                <?php if ($showPacks): ?>
                    <?php if (empty($packs)): ?>
                        <div class="text-center py-20 bg-gray-800 rounded-xl border border-gray-700">
                            <p class="text-gray-400">No packs are available yet.</p>
                        </div>
                    <?php else: ?>
                        <h2 class="text-2xl font-bold text-white mb-2">Packs <span class="text-gray-600 text-sm font-normal">(<?= count($packs) ?>)</span></h2>
                        <p class="text-sm text-gray-400 mb-6">Install a whole set of apps in one step. Use <strong class="text-green-400">Install to PortaPack</strong> in Chrome, or download the pack, copy it to <code class="bg-gray-800 text-green-400 px-1 rounded">/FIRMWARE</code> and open it with the Flash Utility.</p>
                        <div class="space-y-6">
                            <?php foreach ($packs as $pack): ?>
                                <div class="bg-gray-800 rounded-xl border border-gray-700 shadow-lg p-5">
                                    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h3 class="text-xl font-bold text-white font-mono uppercase"><?= htmlspecialchars($pack['name'] === 'all' ? 'All apps' : str_replace('_', ' ', $pack['name'])) ?></h3>
                                            <span class="text-xs font-mono text-green-400 bg-gray-900 px-2 py-1 rounded border border-green-900">v<?= $pack['version'] ?></span>
                                        </div>
                                        <div class="flex items-center gap-3 text-xs text-gray-400">
                                            <span><?= count($pack['apps']) ?> app<?= count($pack['apps']) === 1 ? '' : 's' ?> • <?= number_format($pack['size'] / 1024, 1) ?> KB</span>
                                            <div class="flex items-center bg-gray-900 px-2 py-1 rounded border border-gray-700" title="Total downloads">
                                                <svg class="w-3 h-3 mr-1 text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                                <span class="pp-dl-count"><?= $pack['downloads'] ?></span>
                                            </div>
                                        </div>
                                    </div>

                                    <details class="mb-4 bg-gray-900 rounded-lg border border-gray-700">
                                        <summary class="cursor-pointer px-4 py-2 text-sm text-gray-300 hover:text-white">
                                            <?= htmlspecialchars(implode(', ', array_keys($pack['apps']))) ?>
                                        </summary>
                                        <ul class="divide-y divide-gray-800 border-t border-gray-700">
                                            <?php foreach ($pack['apps'] as $appName => $appDesc): ?>
                                                <li class="px-4 py-2 sm:flex sm:gap-4">
                                                    <span class="block sm:w-40 shrink-0 font-mono text-sm text-green-400 break-all"><?= htmlspecialchars($appName) ?></span>
                                                    <span class="text-sm text-gray-400 whitespace-pre-wrap"><?= htmlspecialchars($appDesc !== '' ? $appDesc : 'No description available.') ?></span>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </details>

                                    <div class="flex gap-2">
                                        <a href="?pack=<?= urlencode($pack['name']) ?>" 
                                           class="flex-1 text-center bg-gray-700 hover:bg-gray-600 text-white font-bold py-2 px-3 rounded transition-colors border border-gray-600 hover:border-gray-500 text-sm">
                                            Download
                                        </a>
                                        <button type="button"
                                                data-upload-url="?pack=<?= urlencode($pack['name']) ?>"
                                                data-app-filename="<?= htmlspecialchars($pack['name'] . '.ppapps.tar') ?>"
                                                data-pack="1"
                                                onclick="uploadAppToPP(this)"
                                                title="Upload and install on PortaPack via USB Serial (Chrome)"
                                                class="flex-1 text-center bg-green-700 hover:bg-green-600 text-white font-bold py-2 px-3 rounded transition-colors border border-green-600 hover:border-green-400 text-sm">
                                            Install to PortaPack
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php elseif ($selectedCategory === ''): ?>
                    <div class="text-center py-20 text-gray-500">Select a category from the list.</div>
                <?php elseif (empty($apps)): ?>
                    <div class="text-center py-20 bg-gray-800 rounded-xl border border-gray-700">
                        <p class="text-gray-400">No apps have been uploaded to this category yet.</p>
                    </div>
                <?php else: ?>
                    <h2 class="text-2xl font-bold text-white mb-6 capitalize"><?= htmlspecialchars($selectedCategory) ?> <span class="text-gray-600 text-sm font-normal">(<?= count($apps) ?> app<?= count($apps) > 1 ? 's' : '' ?>)</span></h2>
                <?php if ($categoryInfo !== ''): ?>
                    <div class="mb-6 bg-green-900/30 border border-green-700 text-green-100 rounded-lg px-4 py-3 whitespace-pre-wrap"><?= $categoryInfo ?></div>
                <?php endif; ?>    
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-2 gap-6">
                        <?php foreach ($apps as $app): ?>
                            <?php $safeId = htmlspecialchars($app['name']); ?>
                            <div class="bg-gray-800 rounded-xl border border-gray-700 overflow-hidden shadow-lg transition-transform hover:-translate-y-1 duration-300 flex flex-col">
                                
                                <?php if (!empty($app['images'])): ?>
                                    <div class="relative group">
                                        <div id="gallery-<?= $safeId ?>" class="h-64 flex overflow-x-auto snap-x snap-mandatory scrollbar-hide bg-black border-b border-gray-700 scroll-smooth">
                                            <?php foreach ($app['images'] as $imgSrc): ?>
                                                <div class="snap-center shrink-0 w-full h-full flex items-center justify-center p-2">
                                                    <img src="<?= htmlspecialchars($imgSrc) ?>" alt="Screenshot" class="object-contain w-full h-full opacity-90 hover:opacity-100 transition-opacity">
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        
                                        <?php if (count($app['images']) > 1): ?>
                                            <button onclick="document.getElementById('gallery-<?= $safeId ?>').scrollBy({left: -300, behavior: 'smooth'})" 
                                                    class="absolute left-2 top-1/2 -translate-y-1/2 bg-gray-900/80 text-white w-8 h-8 rounded-full flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity border border-gray-600 hover:bg-gray-700 focus:outline-none">
                                                &#10094;
                                            </button>
                                            <button onclick="document.getElementById('gallery-<?= $safeId ?>').scrollBy({left: 300, behavior: 'smooth'})" 
                                                    class="absolute right-2 top-1/2 -translate-y-1/2 bg-gray-900/80 text-white w-8 h-8 rounded-full flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity border border-gray-600 hover:bg-gray-700 focus:outline-none">
                                                &#10095;
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (count($app['images']) > 1): ?>
                                        <div class="bg-gray-950 text-center text-xs text-gray-400 py-1 font-mono tracking-widest border-b border-gray-700">
                                            ⟷ <?= count($app['images']) ?> IMAGES
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div class="h-64 bg-gray-900 flex items-center justify-center border-b border-gray-700">
                                        <span class="text-gray-700 font-mono text-sm">[ NO SCREENSHOT ]</span>
                                    </div>
                                <?php endif; ?>

                                <div class="p-5 flex-grow flex flex-col">
                                    <div class="flex items-center justify-between mb-2">
                                        <div class="flex items-center mr-2">
                                            <h3 class="text-xl font-bold text-white font-mono uppercase truncate mr-2"><?= htmlspecialchars($app['name']) ?>.ppmp</h3>
                                            <span class="text-xs font-mono text-green-400 bg-gray-900 px-2 py-1 rounded border border-green-900">v<?= $app['version'] ?></span>
                                        </div>
                                        
                                        <div class="flex items-center space-x-3 flex-shrink-0">
                                            <div class="text-xs text-gray-400 flex items-center bg-gray-900 px-2 py-1 rounded border border-gray-700" title="Összes letöltés">
                                                <svg class="w-3 h-3 mr-1 text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                                <span class="pp-dl-count"><?= $app['downloads'] ?></span>
                                            </div>

                                            <?php if (!empty($app['videoLink'])): ?>
                                                <a href="<?= htmlspecialchars($app['videoLink']) ?>" target="_blank" title="Videó megtekintése" class="text-red-500 hover:text-red-400 transition-transform hover:scale-110">
                                                    <svg class="w-7 h-7" fill="currentColor" viewBox="0 0 24 24"><path d="M19.615 3.184c-3.604-.246-11.631-.245-15.23 0-3.897.266-4.356 2.62-4.385 8.816.029 6.185.484 8.549 4.385 8.816 3.6.245 11.626.246 15.23 0 3.897-.266 4.356-2.62 4.385-8.816-.029-6.185-.484-8.549-4.385-8.816zm-10.615 12.816v-8l8 3.993-8 4.007z"/></svg>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    
                                    <p class="text-gray-400 text-sm mb-4 flex-grow whitespace-pre-wrap"><?= $app['desc'] ?></p>
                                    
                                    <div class="mt-auto flex gap-2">
                                        <a href="?cat=<?= urlencode($selectedCategory) ?>&download=<?= urlencode($app['name']) ?>" 
                                           class="flex-1 text-center bg-gray-700 hover:bg-gray-600 text-white font-bold py-2 px-3 rounded transition-colors flex items-center justify-center space-x-2 border border-gray-600 hover:border-gray-500 text-sm">
                                            <svg class="w-4 h-4 text-green-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                            <span>Download</span>
                                        </a>
                                        <button type="button"
                                                data-upload-url="?cat=<?= urlencode($selectedCategory) ?>&download=<?= urlencode($app['name']) ?>"
                                                data-app-filename="<?= htmlspecialchars($app['name'] . '.ppmp', ENT_QUOTES, 'UTF-8') ?>"
                                                onclick="uploadAppToPP(this)"
                                                title="Upload directly to PortaPack /APPS via USB Serial (Chrome)"
                                                class="flex-1 text-center bg-green-700 hover:bg-green-600 text-white font-bold py-2 px-3 rounded transition-colors flex items-center justify-center space-x-2 border border-green-600 hover:border-green-400 text-sm">
                                            <svg class="w-4 h-4 text-green-200 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                                            <span>Upload to PP</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <!-- Upload to PortaPack Modal -->
    <div id="pp-upload-modal" class="hidden fixed inset-0 z-50 bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-gray-800 border border-gray-700 rounded-xl shadow-2xl max-w-md w-full overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-700 flex items-center justify-between">
                <div>
                    <h3 class="text-lg font-bold text-white flex items-center space-x-2">
                        <span id="pp-modal-title" class="neon-green">Upload to PP</span>
                    </h3>
                    <p id="pp-modal-target" class="text-xs font-mono text-gray-400 mt-0.5">/APPS/</p>
                </div>
                <span id="pp-modal-device" class="hidden text-xs font-mono bg-gray-900 text-green-400 px-2 py-1 rounded border border-green-900"></span>
            </div>

            <div class="p-5 space-y-4">
                <div id="pp-modal-status" class="text-sm text-gray-200">Preparing...</div>

                <div class="w-full bg-gray-900 rounded-full h-3 overflow-hidden border border-gray-700">
                    <div id="pp-progress-bar" class="bg-green-500 h-full transition-all duration-150" style="width: 0%"></div>
                </div>

                <div class="flex justify-between text-xs font-mono text-gray-400">
                    <span id="pp-progress-bytes">0 / 0 KB</span>
                    <span id="pp-progress-speed">0%</span>
                </div>

                <div id="pp-modal-error" class="hidden bg-red-900/40 border border-red-700 text-red-200 text-xs rounded-lg p-3 whitespace-pre-wrap font-mono"></div>
            </div>

            <div class="px-5 py-3 bg-gray-900/60 border-t border-gray-700 flex items-center justify-between">
                <button id="pp-btn-disconnect" type="button" onclick="disconnectPP()" class="hidden text-xs text-gray-400 hover:text-red-400 transition-colors">
                    Disconnect serial
                </button>
                <div class="flex items-center space-x-2 ml-auto">
                    <button id="pp-btn-cancel" type="button" onclick="cancelPPUpload()" class="hidden bg-red-700 hover:bg-red-600 text-white text-sm font-semibold px-4 py-1.5 rounded border border-red-500 transition-colors">
                        Cancel
                    </button>
                    <button id="pp-btn-close" type="button" onclick="closePPModal()" class="hidden bg-gray-700 hover:bg-gray-600 text-white text-sm font-semibold px-4 py-1.5 rounded border border-gray-600 transition-colors">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        const PORTAPACK_FILTERS = [{ usbVendorId: 0x1D50, usbProductId: 0x6018 }];
        const textEncoder = new TextEncoder();

        class PortaPackSerial {
            constructor() {
                this.port = null;
                this.reader = null;
                this.writer = null;
                this.readLoopPromise = null;
                this.rxBuffer = '';
                this.waiters = [];
                this.connected = false;
                this.usbRxPacket = 64;
                this.firmwareVersion = '';
                this.probed = false;
                this.onDisconnectCallback = null;

                if ('serial' in navigator) {
                    navigator.serial.addEventListener('disconnect', (e) => {
                        if (this.port && e.target === this.port) {
                            this._handleUnexpectedDisconnect();
                        }
                    });
                }
            }

            isConnected() {
                return this.connected && this.port !== null;
            }

            async connect() {
                if (!('serial' in navigator)) {
                    throw new Error('Web Serial API is not available.\nPlease use Google Chrome / Edge over HTTPS (or localhost).');
                }

                if (this.isConnected()) {
                    return;
                }

                const port = await navigator.serial.requestPort({ filters: PORTAPACK_FILTERS });

                try {
                    await port.open({ baudRate: 115200 });
                } catch (err) {
                    throw new Error('Could not open serial port. Make sure no other app or tab (e.g. Mayhem Hub) is using the PortaPack.\n(' + err.message + ')');
                }

                try {
                    await port.setSignals({ dataTerminalReady: true, requestToSend: false });
                } catch (_) {
                    // Some platforms/drivers may not support explicit signal control
                }

                this.port = port;
                this.writer = port.writable.getWriter();
                this.reader = port.readable.getReader();
                this.rxBuffer = '';
                this.waiters = [];
                this.connected = true;
                this.probed = false;
                this.firmwareVersion = '';
                this.usbRxPacket = 64;

                this.readLoopPromise = this._readLoop();
            }

            async disconnect() {
                this.connected = false;
                this.probed = false;
                this._rejectWaiters(new Error('Serial port disconnected.'));

                if (this.reader) {
                    try { await this.reader.cancel(); } catch (_) {}
                    try { this.reader.releaseLock(); } catch (_) {}
                    this.reader = null;
                }
                if (this.readLoopPromise) {
                    try { await this.readLoopPromise; } catch (_) {}
                    this.readLoopPromise = null;
                }
                if (this.writer) {
                    try { this.writer.releaseLock(); } catch (_) {}
                    this.writer = null;
                }
                if (this.port) {
                    try { await this.port.close(); } catch (_) {}
                    this.port = null;
                }
                this.rxBuffer = '';
            }

            _handleUnexpectedDisconnect() {
                this.connected = false;
                this.probed = false;
                this._rejectWaiters(new Error('PortaPack USB connection was lost.'));
                if (this.reader) {
                    try { this.reader.releaseLock(); } catch (_) {}
                    this.reader = null;
                }
                if (this.writer) {
                    try { this.writer.releaseLock(); } catch (_) {}
                    this.writer = null;
                }
                this.port = null;
                this.rxBuffer = '';
                if (typeof this.onDisconnectCallback === 'function') {
                    this.onDisconnectCallback();
                }
            }

            async _readLoop() {
                const decoder = new TextDecoder('latin1');
                try {
                    while (this.connected && this.reader) {
                        const { value, done } = await this.reader.read();
                        if (done) {
                            break;
                        }
                        if (value && value.length > 0) {
                            this.rxBuffer += decoder.decode(value);
                            this._notifyWaiters();
                        }
                    }
                } catch (err) {
                    if (this.connected) {
                        this._handleUnexpectedDisconnect();
                    }
                }
            }

            _notifyWaiters() {
                if (this.waiters.length === 0) return;
                const remaining = [];
                for (const w of this.waiters) {
                    if (w.predicate(this.rxBuffer)) {
                        clearTimeout(w.timer);
                        w.resolve();
                    } else {
                        remaining.push(w);
                    }
                }
                this.waiters = remaining;
            }

            _rejectWaiters(err) {
                const list = this.waiters;
                this.waiters = [];
                for (const w of list) {
                    clearTimeout(w.timer);
                    w.reject(err);
                }
            }

            _waitFor(predicate, timeoutMs, timeoutMsg) {
                if (predicate(this.rxBuffer)) {
                    return Promise.resolve();
                }
                if (!this.connected) {
                    return Promise.reject(new Error('PortaPack is not connected.'));
                }
                return new Promise((resolve, reject) => {
                    const waiter = {
                        predicate,
                        resolve,
                        reject,
                        timer: setTimeout(() => {
                            this.waiters = this.waiters.filter((w) => w !== waiter);
                            reject(new Error(timeoutMsg || 'Timed out waiting for PortaPack response.'));
                        }, timeoutMs)
                    };
                    this.waiters.push(waiter);
                });
            }

            async writeRaw(bytes) {
                if (!this.connected || !this.writer) {
                    throw new Error('Serial port is not connected.');
                }
                await this.writer.write(bytes);
            }

            async writeText(str) {
                await this.writeRaw(textEncoder.encode(str));
            }

            async waitForPrompt(timeoutMs = 5000) {
                await this._waitFor((buf) => buf.includes('ch> '), timeoutMs, 'Timed out waiting for PortaPack shell prompt (ch> ).');
                const idx = this.rxBuffer.indexOf('ch> ');
                const before = this.rxBuffer.slice(0, idx);
                this.rxBuffer = this.rxBuffer.slice(idx + 4);
                return before;
            }

            async syncPrompt() {
                await new Promise((r) => setTimeout(r, 120));
                for (let attempt = 0; attempt < 3; attempt++) {
                    this.rxBuffer = '';
                    await this.writeText('\r');
                    try {
                        await this.waitForPrompt(1500);
                        await new Promise((r) => setTimeout(r, 40));
                        this.rxBuffer = '';
                        return;
                    } catch (err) {
                        if (attempt === 2) {
                            throw new Error('PortaPack shell did not respond. Make sure the PortaPack is powered on and not in HackRF/DFU/SD-over-USB mode.');
                        }
                    }
                }
            }

            async sendCommand(cmd, timeoutMs = 5000) {
                this.rxBuffer = '';
                await this.writeText(cmd + '\r');
                const raw = await this.waitForPrompt(timeoutMs);
                const lines = raw.split(/\r?\n/).map((l) => l.trim()).filter((l) => l.length > 0);
                if (lines.length > 0 && lines[0] === cmd.trim()) {
                    lines.shift();
                }
                return lines.join('\n');
            }

            async probeDevice() {
                await this.syncPrompt();
                if (this.probed) return;

                const infoOut = await this.sendCommand('info', 5000);
                const rxMatch = infoOut.match(/USB RX Packet:\s*(\d+)/i);
                this.usbRxPacket = rxMatch ? parseInt(rxMatch[1], 10) : 64;

                const verMatch = infoOut.match(/Mayhem Version:\s*(.+)/i);
                this.firmwareVersion = verMatch ? verMatch[1].trim() : '';
                this.probed = true;
            }

            async writeBinaryChunk(chunk, writeSliceSize) {
                const len = chunk.length;
                const readyMarker = 'send ' + len + ' bytes\r\n';
                this.rxBuffer = '';
                await this.writeText('fwb ' + len + '\r');

                await this._waitFor(
                    (buf) => buf.includes(readyMarker) || buf.includes('ch> '),
                    5000,
                    'Timed out waiting for fwb ready response.'
                );

                if (!this.rxBuffer.includes(readyMarker)) {
                    const idx = this.rxBuffer.indexOf('ch> ');
                    const errText = idx >= 0 ? this.rxBuffer.slice(0, idx) : this.rxBuffer;
                    this.rxBuffer = idx >= 0 ? this.rxBuffer.slice(idx + 4) : '';
                    if (errText.includes('fwb ?')) {
                        return 'UNSUPPORTED_FWB';
                    }
                    throw new Error('PortaPack rejected fwb command: ' + errText.trim());
                }

                const markerIdx = this.rxBuffer.indexOf(readyMarker);
                this.rxBuffer = this.rxBuffer.slice(markerIdx + readyMarker.length);

                for (let pos = 0; pos < len; pos += writeSliceSize) {
                    if (this.rxBuffer.includes('ch> ') || this.rxBuffer.includes('Error')) {
                        break;
                    }
                    const slice = chunk.subarray(pos, Math.min(pos + writeSliceSize, len));
                    await this.writeRaw(slice);
                }

                const raw = await this.waitForPrompt(10000);
                const cleaned = raw.trim();
                if (!/\bok\b/i.test(cleaned) || /error/i.test(cleaned)) {
                    throw new Error('Write error on PortaPack: ' + (cleaned || 'unknown error'));
                }
                return 'OK';
            }

            async writeHexChunk(chunk) {
                let hex = '';
                for (let i = 0; i < chunk.length; i++) {
                    hex += chunk[i].toString(16).toUpperCase().padStart(2, '0');
                }
                const res = await this.sendCommand('fwrite ' + hex, 5000);
                if (!/\bok\b/i.test(res) || /error/i.test(res)) {
                    throw new Error('Hex write error on PortaPack: ' + (res || 'unknown error'));
                }
            }
        }

        const ppSerial = new PortaPackSerial();
        let isUploading = false;
        let abortRequested = false;

        const modalEl = document.getElementById('pp-upload-modal');
        const targetEl = document.getElementById('pp-modal-target');
        const deviceEl = document.getElementById('pp-modal-device');
        const statusEl = document.getElementById('pp-modal-status');
        const progressBarEl = document.getElementById('pp-progress-bar');
        const bytesEl = document.getElementById('pp-progress-bytes');
        const speedEl = document.getElementById('pp-progress-speed');
        const errorEl = document.getElementById('pp-modal-error');
        const cancelBtn = document.getElementById('pp-btn-cancel');
        const closeBtn = document.getElementById('pp-btn-close');
        const disconnectBtn = document.getElementById('pp-btn-disconnect');
        const connBarEl = document.getElementById('pp-connection-bar');
        const connLabelEl = document.getElementById('pp-connection-label');

        function updateConnectionUI() {
            if (ppSerial.isConnected()) {
                const label = ppSerial.firmwareVersion
                    ? 'PortaPack ' + ppSerial.firmwareVersion
                    : 'PortaPack connected';
                connLabelEl.textContent = label;
                connBarEl.classList.remove('hidden');

                const modeLabel = ppSerial.usbRxPacket >= 512 ? '512B USB' : '64B USB';
                deviceEl.textContent = (ppSerial.firmwareVersion ? ppSerial.firmwareVersion + ' • ' : '') + modeLabel;
                deviceEl.classList.remove('hidden');

                if (!isUploading) {
                    disconnectBtn.classList.remove('hidden');
                }
            } else {
                connBarEl.classList.add('hidden');
                deviceEl.classList.add('hidden');
                disconnectBtn.classList.add('hidden');
            }
        }

        ppSerial.onDisconnectCallback = () => {
            updateConnectionUI();
        };

        function formatKB(bytes) {
            return (bytes / 1024).toFixed(1);
        }

        function openModal(remotePath) {
            document.getElementById('pp-modal-title').textContent = remotePath.endsWith('.ppapps.tar') ? 'Install to PortaPack' : 'Upload to PP';
            targetEl.textContent = remotePath;
            statusEl.textContent = 'Connecting to PortaPack...';
            statusEl.className = 'text-sm text-gray-200';
            progressBarEl.style.width = '0%';
            progressBarEl.className = 'bg-green-500 h-full transition-all duration-150';
            bytesEl.textContent = '0.0 / 0.0 KB';
            speedEl.textContent = '0%';
            errorEl.textContent = '';
            errorEl.classList.add('hidden');
            cancelBtn.classList.remove('hidden');
            cancelBtn.disabled = false;
            closeBtn.classList.add('hidden');
            disconnectBtn.classList.add('hidden');
            modalEl.classList.remove('hidden');
        }

        function setModalFinished(success, message, errDetail) {
            isUploading = false;
            cancelBtn.classList.add('hidden');
            closeBtn.classList.remove('hidden');
            updateConnectionUI();

            statusEl.textContent = message;
            if (success) {
                statusEl.className = 'text-sm text-green-400 font-semibold';
                progressBarEl.style.width = '100%';
                progressBarEl.className = 'bg-green-500 h-full transition-all duration-150';
            } else {
                statusEl.className = 'text-sm text-red-400 font-semibold';
                progressBarEl.className = 'bg-red-500 h-full transition-all duration-150';
                if (errDetail) {
                    errorEl.textContent = errDetail;
                    errorEl.classList.remove('hidden');
                }
            }
        }

        window.closePPModal = function() {
            if (isUploading) return;
            modalEl.classList.add('hidden');
        };

        window.cancelPPUpload = function() {
            if (!isUploading) return;
            abortRequested = true;
            cancelBtn.disabled = true;
            statusEl.textContent = 'Cancelling upload...';
        };

        window.disconnectPP = async function() {
            if (isUploading) return;
            await ppSerial.disconnect();
            updateConnectionUI();
        };

        function listPackFiles(data) {
            const decoder = new TextDecoder('latin1');
            const field = (from, len) => decoder.decode(data.subarray(from, from + len)).split('\0')[0];
            const files = [];
            let pos = 0;

            while (pos + 512 <= data.length && data[pos] !== 0) {
                const name = field(pos, 100);
                const size = parseInt(field(pos + 124, 12), 8);
                const type = field(pos + 156, 1);
                if ((type !== '0' && type !== '') || !/^APPS\/[A-Za-z0-9_-]+\.[A-Za-z0-9]+$/.test(name) ||
                    !Number.isInteger(size) || pos + 512 + size > data.length) {
                    throw new Error('Invalid app pack: unexpected entry "' + name + '".');
                }
                files.push({ path: '/' + name, size });
                pos += 512 + Math.ceil(size / 512) * 512;
            }

            if (files.length === 0) {
                throw new Error('Invalid app pack: no apps found.');
            }
            return files;
        }

        async function getRemoteSize(path) {
            const res = await ppSerial.sendCommand('filesize ' + path, 5000);
            const match = res.match(/^\s*(\d+)\s*$/m);
            return match ? parseInt(match[1], 10) : -1;
        }

        async function ensureDir(dir) {
            statusEl.textContent = 'Ensuring ' + dir + ' directory exists...';
            const res = await ppSerial.sendCommand('mkdir ' + dir, 5000);
            if (!/\bok\b/i.test(res) && !/already exists/i.test(res)) {
                throw new Error('Failed to access ' + dir + ' on SD card: ' + (res || 'no response'));
            }
        }

        window.uploadAppToPP = async function(buttonEl) {
            if (isUploading) return;

            const uploadUrl = buttonEl.dataset.uploadUrl;
            const filename = buttonEl.dataset.appFilename;
            const isPack = buttonEl.dataset.pack === '1';
            const remoteDir = isPack ? '/FIRMWARE' : '/APPS';
            const remotePath = remoteDir + '/' + filename;

            if (!('serial' in navigator)) {
                openModal(remotePath);
                setModalFinished(
                    false,
                    'Web Serial API not supported',
                    'Please open this page in Google Chrome or Microsoft Edge over HTTPS (or localhost) to upload via USB serial.'
                );
                return;
            }

            if (('filesize ' + remotePath).length >= 63) {
                openModal(remotePath);
                setModalFinished(
                    false,
                    'Filename too long for PortaPack shell',
                    'Path "' + remotePath + '" exceeds the 63-character PortaPack shell line limit.'
                );
                return;
            }

            // Connect inside user gesture before any async fetch
            if (!ppSerial.isConnected()) {
                try {
                    await ppSerial.connect();
                } catch (err) {
                    if (err && err.name === 'NotFoundError') {
                        return; // User cancelled the Chrome port picker
                    }
                    openModal(remotePath);
                    setModalFinished(false, 'Connection failed', err.message || String(err));
                    return;
                }
            }

            isUploading = true;
            abortRequested = false;
            openModal(remotePath);

            let fileOpened = false;
            let uploadIncomplete = false;

            try {
                statusEl.textContent = 'Downloading ' + filename + ' from server...';
                const resp = await fetch(uploadUrl, { cache: 'no-store' });
                if (!resp.ok) {
                    throw new Error('Server returned HTTP ' + resp.status + ' while downloading ' + filename + '.');
                }
                const contentType = (resp.headers.get('content-type') || '').toLowerCase();
                if (contentType.includes('text/html') && !resp.url.toLowerCase().endsWith(isPack ? '.ppapps.tar' : '.ppmp')) {
                    const text = await resp.text();
                    throw new Error('Server error: ' + text.slice(0, 200));
                }

                const arrayBuf = await resp.arrayBuffer();
                const fileData = new Uint8Array(arrayBuf);
                if (fileData.length === 0) {
                    throw new Error('Downloaded file is empty.');
                }
                const packFiles = isPack ? listPackFiles(fileData) : [];

                // Update the visible download counter badge on this card
                const cardEl = buttonEl.closest('.bg-gray-800');
                const dlBadge = cardEl ? cardEl.querySelector('.pp-dl-count') : null;
                if (dlBadge) {
                    const currentVal = parseInt(dlBadge.textContent, 10);
                    if (!Number.isNaN(currentVal)) {
                        dlBadge.textContent = String(currentVal + 1);
                    }
                }

                bytesEl.textContent = '0.0 / ' + formatKB(fileData.length) + ' KB';

                if (abortRequested) {
                    throw new Error('CANCELLED');
                }

                statusEl.textContent = 'Checking PortaPack shell...';
                try {
                    await ppSerial.probeDevice();
                } catch (probeErr) {
                    if (!ppSerial.probed) {
                        await ppSerial.disconnect();
                    }
                    throw probeErr;
                }
                updateConnectionUI();

                // Close any stale open file handle on PortaPack
                await ppSerial.sendCommand('fclose', 3000);

                // Ensure /APPS directory exists
                await ensureDir('/APPS');
                if (isPack) {
                    await ensureDir(remoteDir);
                    await ppSerial.sendCommand('unlink ' + remotePath, 5000);
                }

                // Open and truncate target file so existing files are overwritten cleanly
                statusEl.textContent = 'Opening ' + remotePath + '...';
                const openRes = await ppSerial.sendCommand('fopen ' + remotePath, 5000);
                if (!/\bok\b/i.test(openRes) || /error/i.test(openRes)) {
                    throw new Error('Failed to open ' + remotePath + ': ' + (openRes || 'no response'));
                }
                fileOpened = true;
                uploadIncomplete = true;

                const seekRes = await ppSerial.sendCommand('fseek 0', 5000);
                if (!/\bok\b/i.test(seekRes) || /error/i.test(seekRes)) {
                    throw new Error('Failed to seek file: ' + seekRes);
                }

                const truncRes = await ppSerial.sendCommand('ftruncate', 5000);
                if (!/\bok\b/i.test(truncRes) || /error/i.test(truncRes)) {
                    throw new Error('Failed to truncate file: ' + truncRes);
                }

                const highSpeedSafe = ppSerial.usbRxPacket >= 512;
                const fwbChunkSize = highSpeedSafe ? 4096 : 64;
                const writeSliceSize = highSpeedSafe ? 512 : 64;
                let useHexFallback = false;

                statusEl.textContent = 'Uploading ' + filename + '...';
                const startTime = performance.now();
                let offset = 0;

                while (offset < fileData.length) {
                    if (abortRequested) {
                        throw new Error('CANCELLED');
                    }

                    if (!useHexFallback) {
                        const chunkLen = Math.min(fwbChunkSize, fileData.length - offset);
                        const chunk = fileData.subarray(offset, offset + chunkLen);
                        const res = await ppSerial.writeBinaryChunk(chunk, writeSliceSize);
                        if (res === 'UNSUPPORTED_FWB') {
                            useHexFallback = true;
                            continue;
                        }
                        offset += chunkLen;
                    } else {
                        const chunkLen = Math.min(24, fileData.length - offset);
                        const chunk = fileData.subarray(offset, offset + chunkLen);
                        await ppSerial.writeHexChunk(chunk);
                        offset += chunkLen;
                    }

                    const pct = Math.min(100, Math.round((offset / fileData.length) * 100));
                    const elapsedSec = Math.max(0.05, (performance.now() - startTime) / 1000);
                    const kbps = (offset / 1024 / elapsedSec).toFixed(1);

                    progressBarEl.style.width = pct + '%';
                    bytesEl.textContent = formatKB(offset) + ' / ' + formatKB(fileData.length) + ' KB';
                    speedEl.textContent = pct + '% • ' + kbps + ' KB/s';
                }

                statusEl.textContent = 'Closing file and syncing SD card...';
                const closeRes = await ppSerial.sendCommand('fclose', 5000);
                fileOpened = false;
                if (!/\bok\b/i.test(closeRes) || /error/i.test(closeRes)) {
                    throw new Error('Failed to close/sync file: ' + closeRes);
                }

                statusEl.textContent = 'Verifying uploaded file size...';
                const remoteSize = await getRemoteSize(remotePath);
                if (remoteSize !== fileData.length) {
                    throw new Error('Size verification failed (expected ' + fileData.length + ' bytes, got ' + remoteSize + ' bytes).');
                }

                if (isPack && abortRequested) {
                    throw new Error('CANCELLED');
                }
                uploadIncomplete = false;

                if (isPack) {
                    cancelBtn.classList.add('hidden');
                    statusEl.textContent = 'Installing apps, do not disconnect...';
                    const flashRes = await ppSerial.sendCommand('flash ' + remotePath, 600000);
                    if (!/Flashing started/i.test(flashRes) || /error|not found/i.test(flashRes)) {
                        throw new Error('Install failed (is your firmware up to date?): ' + (flashRes || 'no response'));
                    }

                    statusEl.textContent = 'Verifying installed apps...';
                    for (const file of packFiles) {
                        if (await getRemoteSize(file.path) !== file.size) {
                            throw new Error('Install verification failed for ' + file.path + '.');
                        }
                    }
                }

                const totalSec = ((performance.now() - startTime) / 1000).toFixed(1);
                setModalFinished(
                    true,
                    isPack
                        ? 'Install complete! ' + packFiles.length + ' apps installed to /APPS in ' + totalSec + 's.'
                        : 'Upload complete! ' + filename + ' saved to /APPS (' + formatKB(fileData.length) + ' KB in ' + totalSec + 's).'
                );
            } catch (err) {
                const wasCancelled = err && err.message === 'CANCELLED';

                if (ppSerial.isConnected()) {
                    if (fileOpened) {
                        try {
                            await ppSerial.sendCommand('fclose', 3000);
                        } catch (_) {}
                        fileOpened = false;
                    }
                    if (uploadIncomplete) {
                        try {
                            await ppSerial.sendCommand('unlink ' + remotePath, 3000);
                        } catch (_) {}
                    }
                }

                if (wasCancelled) {
                    setModalFinished(false, 'Upload cancelled. Partial file removed from PortaPack.');
                } else {
                    setModalFinished(false, 'Upload failed', err ? (err.message || String(err)) : 'Unknown error');
                }
            }
        };
    })();
    </script>
</body>
</html>