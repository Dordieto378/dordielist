<?php

use Illuminate\Support\Facades\Route;

// Fortify (auth + 2FA)
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\RecoveryCodeController;

// App Controllers
use App\Http\Controllers\AnilistController;
use App\Http\Controllers\DoujinController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\VndbController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\MediaArchiveController;
use App\Http\Controllers\ChapterController;
use App\Http\Controllers\InfoPreviewController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\TmdbController;
use App\Http\Controllers\ConfirmTwoFactorAuthenticationController;

// -----------------------------
// Public
// -----------------------------

Route::get('/healthz', fn () => response('ok', 200));

Route::get('/', [AnilistController::class, 'home'])->middleware('auth')->name('home');

Route::get('/home-paginated', [AnilistController::class, 'paginatedMedia'])
    ->middleware('auth')
    ->name('home.paginated');

Route::get('/search', [SearchController::class, 'index'])
    ->middleware('auth')
    ->name('search.index');

Route::get('/metadata/{category}/{filter}', [AnilistController::class, 'metadata'])
    ->middleware('auth')
    ->name('metadata.show');

Route::get('/notifications', [NotificationController::class, 'index'])
    ->middleware('auth')
    ->name('notifications.index');
Route::post('/notifications/read-visible', [NotificationController::class, 'markVisibleRead'])
    ->middleware('auth')
    ->name('notifications.read-visible');

// Registration
Route::get('/register', [RegisterController::class, 'show'])->name('register');
Route::post('/register', [RegisterController::class, 'register'])->name('register.post');
Route::get('/register/pending', fn () => view('auth.register_pending'))
    ->name('register.pending');

// Admin email confirm
Route::get('/admin/confirm/{user}', [AdminController::class, 'confirm'])
    ->middleware('signed')
    ->name('admin.confirm');

// Login/logout
Route::get('/login',  [AuthenticatedSessionController::class, 'create'])->name('login');
Route::post('/login', [AuthenticatedSessionController::class, 'store']);
Route::post('/logout',[AuthenticatedSessionController::class, 'destroy'])->name('logout');

// 2FA
Route::get('/two_factor_challenge',  [TwoFactorAuthenticatedSessionController::class, 'create'])
    ->name('two-factor.login');
Route::post('/two_factor_challenge', [TwoFactorAuthenticatedSessionController::class, 'store']);

// Media detail pages
Route::get('/media/{id}', [AnilistController::class, 'show'])->middleware('auth')->name('media.show');
Route::get('/vn/{id}',    [VndbController::class, 'show'])->middleware('auth')->name('vn.show');

// VNDB API endpoints
Route::prefix('vndb')->middleware('auth')->group(function () {
    Route::get('search',   [VndbController::class, 'searchVN']);
    Route::get('vn/{id}',  [VndbController::class, 'getVNDetails']);
    Route::get('api-media',[VndbController::class, 'apiList'])->name('vndb.api.media');
});

// Category browsing
Route::get('/category/{category}/{listFilter?}/{mediaStatus?}/{titleOrder?}/{scoreOrder?}/{dateOrder?}',
    [CategoryController::class, 'show'])
    ->middleware('auth')
    ->where('category', '(?i)(ANIMES|MANGAS|MANHWAS|LIGHT-NOVELS|HENTAIS|DOUJINS|VISUAL-NOVEL|MOVIES)')
    ->name('category');

Route::get('/movie/{media}', [TmdbController::class, 'show'])
    ->middleware('auth')
    ->name('movies.show');

// Doujin pages
Route::get('/doujin/{media}', [DoujinController::class, 'show'])->middleware('auth')->name('doujins.show');

// -----------------------------
// Authenticated
// -----------------------------
Route::middleware('auth')->group(function () {
    Route::get('/info-preview/{width}', InfoPreviewController::class)
        ->whereIn('width', \App\Support\InfoPreview::WIDTHS)
        ->middleware('signed:relative')
        ->name('info.preview');

    // Fortify 2FA management
    Route::prefix('user')->group(function () {
        // Enable/Disable 2FA
        Route::post('/two_factor_authentication',   [TwoFactorAuthenticationController::class, 'store'])
            ->name('two-factor.enable');
        Route::delete('/two_factor_authentication', [TwoFactorAuthenticationController::class, 'destroy'])
            ->name('two-factor.disable');

        // Confirm 2FA
        Route::post('/confirmed-two-factor-authentication', [ConfirmTwoFactorAuthenticationController::class, 'store'])
            ->name('two-factor.confirm');

        // Recovery codes
        Route::post('/two_factor_recovery_codes', [RecoveryCodeController::class, 'store'])
            ->name('two-factor.recovery-codes');
    });

    // Settings area
    Route::prefix('settings')->name('settings.')->group(function () {
        // Profile
        Route::get('/',  [SettingsController::class, 'edit'])->name('profile.edit');
        Route::put('/',  [SettingsController::class, 'update'])->name('profile.update');

        Route::get('/stats', [SettingsController::class, 'stats'])->name('stats');

        // API credentials
        Route::get('/api', [SettingsController::class, 'api'])->name('api');
        Route::put('/api', [SettingsController::class, 'updateApi'])->name('api.update');
        Route::post('/api/tmdb/connect', [TmdbController::class, 'connect'])->name('api.tmdb.connect');
        Route::get('/api/tmdb/callback', [TmdbController::class, 'callback'])->name('api.tmdb.callback');
        Route::delete('/api/tmdb/disconnect', [TmdbController::class, 'disconnect'])->name('api.tmdb.disconnect');

        // Doujin artist management
        Route::get('/doujin-authors', [SettingsController::class, 'doujinAuthors'])->name('doujin-authors');
        Route::put('/doujin-authors/{author}', [SettingsController::class, 'updateDoujinAuthor'])->name('doujin-authors.update');
        Route::post('/doujin-authors/{author}/doujins/{media}/authors', [SettingsController::class, 'attachDoujinAuthor'])->name('doujin-authors.doujins.authors.attach');
        Route::delete('/doujin-authors/{author}/doujins/{media}/authors', [SettingsController::class, 'detachDoujinAuthor'])->name('doujin-authors.doujins.authors.detach');
        Route::delete('/doujin-authors/{author}', [SettingsController::class, 'destroyDoujinAuthor'])->name('doujin-authors.destroy');

        Route::get('/doujin-publishers', [SettingsController::class, 'doujinPublishers'])->name('doujin-publishers');
        Route::post('/doujin-publishers', [SettingsController::class, 'saveDoujinPublisher'])->name('doujin-publishers.store');
        Route::put('/doujin-publishers/{publisher}', [SettingsController::class, 'saveDoujinPublisher'])->name('doujin-publishers.update');
        Route::delete('/doujin-publishers/{publisher}', [SettingsController::class, 'destroyDoujinPublisher'])->name('doujin-publishers.destroy');

        // Users
        Route::get('/users', [SettingsController::class, 'users'])->name('users');
        Route::put('/users/{user}', [SettingsController::class, 'updateManagedUser'])->name('users.update');

        // Security / 2FA
        Route::view('/security', 'settings.security')->name('security');
    });

    // Collections
    Route::prefix('collection')->group(function () {
        // Index + create
        Route::get('/',        [CollectionController::class, 'index'])->name('collection.index');
        Route::get('/create',  [CollectionController::class, 'create'])->name('collection.create');
        Route::post('/',       [CollectionController::class, 'store'])->name('collection.store');

        // Show / delete / rename
        Route::get('{collection}',              [CollectionController::class, 'show'])->name('collection.show');
        Route::delete('{collection}',           [CollectionController::class, 'destroy'])->name('collection.destroy');
        Route::patch('{collection}/rename',     [CollectionController::class, 'rename'])->name('collection.rename');

        // Favorite toggle
        Route::post('/favorites/toggle', [FavoriteController::class, 'toggle'])->name('favorites.toggle');

        // Attach/Remove media
        Route::post('/attach-media',                [CollectionController::class, 'attachMedia'])->name('collection.attachMedia');
        Route::post('/{collection}/item/remove',    [CollectionController::class, 'removeItem'])->name('collection.item.remove');

        //  Random item picker
        Route::get('/collections/{collection}/random', [CollectionController::class, 'random'])
            ->name('collection.random');
    });

    Route::patch('/media/{media}/entry', [AnilistController::class, 'updateEntry'])->name('media.entry.update');
    Route::delete('/media/{media}', [AnilistController::class, 'destroy'])->name('media.destroy');
    Route::patch('/vn/{media}/entry', [VndbController::class, 'updateEntry'])->name('vn.entry.update');
    Route::patch('/doujin/{media}/entry', [DoujinController::class, 'updateEntry'])->name('doujin.entry.update');
    Route::get('/doujin/{media}/download', [DoujinController::class, 'download'])->name('doujin.download');
    Route::delete('/doujin/{media}', [DoujinController::class, 'destroy'])->name('doujin.destroy');
    Route::post('/doujin/upload/chunk', [DoujinController::class, 'uploadChunk'])->name('doujin.upload.chunk');
    Route::post('/doujin/upload/complete', [DoujinController::class, 'completeUpload'])->name('doujin.upload.complete');
    Route::post('/doujin/upload', [DoujinController::class, 'storeUploaded'])->name('doujin.upload');
    // Stored video archives & chapter management
    Route::post('/media/{media}/archive/upload/chunk', [MediaArchiveController::class, 'uploadChunk'])->name('media-archives.upload.chunk');
    Route::post('/media/{media}/archive/upload/complete', [MediaArchiveController::class, 'completeUpload'])->name('media-archives.upload.complete');
    Route::post('/media/{media}/archive', [MediaArchiveController::class, 'store'])->name('media-archives.store');
    Route::get('/media/{media}/archive/download', [MediaArchiveController::class, 'download'])->name('media-archives.download');
    Route::delete('/media/{media}/archive', [MediaArchiveController::class, 'destroy'])->name('media-archives.destroy');

    Route::post('/media/{media}/chapters/upload/chunk', [ChapterController::class, 'uploadChunk'])->name('chapters.upload.chunk');
    Route::post('/media/{media}/chapters/upload/complete', [ChapterController::class, 'completeUpload'])->name('chapters.upload.complete');
    Route::post('/media/{media}/chapters/upload', [ChapterController::class, 'storeUploaded'])->name('chapters.upload');
    Route::delete('/media/{media}/chapters/reset', [ChapterController::class, 'resetUploaded'])->name('chapters.reset');
    Route::post('/media/{media}/chapters/{chapter}/progress', [ChapterController::class, 'saveProgress'])->name('chapters.progress');
    Route::get('/reader/pages/{page}/image', [ChapterController::class, 'readerPageImage'])
        ->middleware('signed')
        ->name('reader.page.image');
    Route::get('/media/{media}/chapters/{chapter}/{page?}', [ChapterController::class, 'readPage'])->name('chapters.page');

    // VN tools
    Route::post('/vn/{media}/nsfw',   [VndbController::class,     'markNsfw'])->name('vn.markNsfw');

    //sync with API
    Route::post('/anilist/sync', [AnilistController::class, 'syncFromAnilist'])->name('anilist.sync');
    Route::post('/vndb/sync',    [VndbController::class,    'syncFromVndb'])->name('vndb.sync');
    Route::post('/doujin/sync', [DoujinController::class, 'syncAll'])->name('doujin.sync');
    Route::post('/tmdb/movies', [TmdbController::class, 'import'])->name('tmdb.movies.import');
    Route::post('/tmdb/movies/{media}/refresh', [TmdbController::class, 'refresh'])->name('tmdb.movies.refresh');
    Route::patch('/movie/{media}/entry', [TmdbController::class, 'updateEntry'])->name('movies.entry.update');
    Route::delete('/movie/{media}', [TmdbController::class, 'destroy'])->name('movies.destroy');
});
