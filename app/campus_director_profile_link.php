<?php if (($user['role'] ?? '') === 'campus_director'): ?>
<a href="<?= e(url('/campusdirector/my_profile.php')) ?>"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" style="vertical-align:middle;margin-right:8px"><path d="M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0M4 21v-2a8 6 0 0 1 16 0v2"/></svg>My Profile</a>
<?php endif; ?>
