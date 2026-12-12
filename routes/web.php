<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Settings\InvitationController;
use App\Http\Controllers\Settings\MemberController;
use App\Http\Controllers\Settings\OrganizationSettingsController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\RoleController;
use App\Http\Controllers\Settings\TeamSettingsController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\WorkspaceOverviewController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/organizations/create', [OrganizationController::class, 'create'])
    ->middleware('auth')
    ->name('organizations.create');

Route::get('/organizations/select', [OrganizationController::class, 'select'])
    ->middleware('auth')
    ->name('organizations.select');

Route::post('/organizations', [OrganizationController::class, 'store'])
    ->middleware('auth')
    ->name('organizations.store');

Route::post('/organizations/switch', [OrganizationController::class, 'switchOrganization'])
    ->middleware('auth')
    ->name('organizations.switch');

Route::middleware(['auth', 'active.organization'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('/workspace', [WorkspaceOverviewController::class, 'index'])
        ->name('workspace.overview');

    Route::get('/search', SearchController::class)
        ->name('search.global');

    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])
        ->name('notifications.readAll');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->name('notifications.read');

    Route::get('/reports', [ReportController::class, 'index'])
        ->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])
        ->name('reports.export');

    Route::resource('leads', LeadController::class)
        ->only(['index', 'store', 'show', 'update', 'destroy']);

    Route::resource('contacts', ContactController::class)
        ->only(['index', 'store', 'show', 'update', 'destroy']);

    Route::resource('companies', CompanyController::class)
        ->only(['index', 'store', 'show', 'update', 'destroy']);

    Route::resource('deals', DealController::class)
        ->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::patch('/deals/{deal}/stage', [DealController::class, 'updateStage'])
        ->name('deals.stage');

    Route::resource('activities', ActivityController::class)
        ->only(['index', 'store', 'show', 'update', 'destroy']);

    Route::resource('tasks', TaskController::class)
        ->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::patch('/tasks/{task}/complete', [TaskController::class, 'complete'])
        ->name('tasks.complete');
    Route::patch('/tasks/{task}/reopen', [TaskController::class, 'reopen'])
        ->name('tasks.reopen');

    // Settings: profile & account (own account only, never by user id)
    Route::get('/settings/profile', [ProfileController::class, 'editProfile'])
        ->name('settings.profile');
    Route::put('/settings/profile', [ProfileController::class, 'updateProfile'])
        ->name('settings.profile.update');
    Route::get('/settings/account', [ProfileController::class, 'editAccount'])
        ->name('settings.account');
    Route::put('/settings/account', [ProfileController::class, 'updatePassword'])
        ->name('settings.account.update');

    // Settings: organization
    Route::get('/settings/organization', [OrganizationSettingsController::class, 'edit'])
        ->name('settings.organization');
    Route::put('/settings/organization', [OrganizationSettingsController::class, 'update'])
        ->name('settings.organization.update');

    // Settings: roles & permissions
    Route::get('/settings/roles', [RoleController::class, 'index'])
        ->name('settings.roles');
    Route::post('/settings/roles', [RoleController::class, 'store'])
        ->name('settings.roles.store');
    Route::put('/settings/roles/{role}', [RoleController::class, 'update'])
        ->name('settings.roles.update');
    Route::delete('/settings/roles/{role}', [RoleController::class, 'destroy'])
        ->name('settings.roles.destroy');
    Route::post('/settings/roles/{role}/duplicate', [RoleController::class, 'duplicate'])
        ->name('settings.roles.duplicate');

    // Settings: members & invitations
    Route::get('/settings/members', [MemberController::class, 'index'])
        ->name('settings.members');
    Route::post('/settings/members/invite', [MemberController::class, 'invite'])
        ->name('settings.members.invite');
    Route::post('/settings/members/invitations/{invitation}/resend', [MemberController::class, 'resend'])
        ->name('settings.members.invitations.resend');
    Route::post('/settings/members/invitations/{invitation}/revoke', [MemberController::class, 'revoke'])
        ->name('settings.members.invitations.revoke');
    Route::put('/settings/members/{membership}/roles', [MemberController::class, 'updateRoles'])
        ->name('settings.members.roles');
    Route::patch('/settings/members/{membership}/status', [MemberController::class, 'updateStatus'])
        ->name('settings.members.status');
    Route::delete('/settings/members/{membership}', [MemberController::class, 'destroy'])
        ->name('settings.members.destroy');

    // Settings: teams
    Route::get('/settings/teams', [TeamSettingsController::class, 'index'])
        ->name('settings.teams');
    Route::post('/settings/teams', [TeamSettingsController::class, 'store'])
        ->name('settings.teams.store');
    Route::put('/settings/teams/{team}', [TeamSettingsController::class, 'update'])
        ->name('settings.teams.update');
    Route::delete('/settings/teams/{team}', [TeamSettingsController::class, 'destroy'])
        ->name('settings.teams.destroy');
    Route::post('/settings/teams/{team}/members', [TeamSettingsController::class, 'addMember'])
        ->name('settings.teams.members.store');
    Route::delete('/settings/teams/{team}/members/{membership}', [TeamSettingsController::class, 'removeMember'])
        ->name('settings.teams.members.destroy');
});

// Invitation acceptance: authenticated users without an active
// organization yet, so deliberately outside the active-organization
// group. The token is verified server-side against its stored hash.
Route::middleware('auth')->group(function (): void {
    Route::get('/invitations/accept', [InvitationController::class, 'show'])
        ->name('invitations.accept');
    Route::post('/invitations/accept', [InvitationController::class, 'accept'])
        ->name('invitations.accept.store');
});

Route::get('/login', function () {
    return Inertia::render('Auth/Login');
})->name('login');

Route::post('/login', [AuthenticatedSessionController::class, 'store'])
    ->middleware('throttle:5,1');

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth');

Route::get('/register', function () {
    return Inertia::render('Auth/Register');
});

Route::post('/register', [RegisteredUserController::class, 'store']);

Route::get('/forgot-password', function () {
    return Inertia::render('Auth/ForgotPassword');
});

Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])
    ->middleware('throttle:5,1');

Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])
    ->name('password.reset');

Route::post('/reset-password', [PasswordResetController::class, 'reset'])
    ->middleware('throttle:10,1');
