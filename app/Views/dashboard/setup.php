<?php
/** @var array<string, mixed> $guide */
$guideCompact = false;
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h1 class="h4 fw-bold mb-0">Run a tournament, step by step</h1>
        <div class="small text-muted">टूर्नामेंट चलाएँ — एक-एक स्टेप में। Tap any step to open it.</div>
    </div>
    <a href="/dashboard" class="btn btn-outline-secondary hk-tap">&larr; Dashboard</a>
</div>
<?php require APP_PATH . '/Views/partials/setup-guide.php'; ?>
<div class="hk-card p-3 p-md-4">
    <h2 class="h6 fw-bold">Quick tips / सुझाव</h2>
    <ul class="small mb-0">
        <li>Players can be imported from a CSV file on the Players page.</li>
        <li>Fixtures page can auto-create all league or knockout matches at once.</li>
        <li>Invite scorers from <a href="/organization/members">Members</a> with the Scorer role; they only see scoring.</li>
        <li>Share the public link of your tournament from the tournament page so fans can follow live.</li>
    </ul>
</div>
