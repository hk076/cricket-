<?php
/**
 * Admin — IPL-Style Live Player Auction Room
 * @var array<int, array<string, mixed>> $auctions
 * @var array<string, mixed>|null $bundle
 */
$csrf = \App\Core\Session::csrfToken();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <div class="small text-uppercase fw-bold hk-brand-accent">Pro League Feature</div>
        <h1 class="h4 fw-bold mb-0" style="color: var(--hk-primary);">Live Player Auction Room</h1>
    </div>
    <?php if ($bundle): ?>
        <a href="/auction/<?= e((string) $bundle['auction']['public_token']) ?>" target="_blank" rel="noopener" class="btn hk-btn-accent btn-sm px-3">Open Big-Screen Projector &#8599;</a>
    <?php endif; ?>
</div>

<div class="row g-4">
    <!-- Left: Create Auction & Select Room -->
    <div class="col-12 col-lg-4">
        <section class="hk-card p-3 mb-3">
            <h2 class="h6 fw-bold mb-2">Create New Auction Room</h2>
            <form method="post" action="/auction" class="d-flex flex-column gap-2">
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                <input type="text" name="title" class="form-control form-control-sm" placeholder="e.g. HK Premier Cup Auction 2026" required>
                <div class="row g-2">
                    <div class="col-6"><input type="number" name="default_purse" class="form-control form-control-sm" value="100000" min="1000" placeholder="Purse ₹"></div>
                    <div class="col-6"><input type="number" name="bid_step" class="form-control form-control-sm" value="5000" min="500" placeholder="Bid Step ₹"></div>
                </div>
                <button type="submit" class="btn hk-btn-primary btn-sm">Create Room</button>
            </form>
        </section>

        <section class="hk-card overflow-hidden">
            <div class="px-3 py-2 border-bottom bg-light fw-bold small">Your Auction Rooms</div>
            <?php if ($auctions === []): ?>
                <div class="p-3 small text-muted text-center">Create your first auction above.</div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($auctions as $au): ?>
                        <a href="/auction?auction=<?= e((string) $au['uuid']) ?>" class="list-group-item list-group-item-action <?= ($bundle && $bundle['auction']['uuid'] === $au['uuid']) ? 'active' : '' ?> small">
                            <div class="fw-bold"><?= e((string) $au['title']) ?></div>
                            <div class="opacity-75"><?= (int) $au['teams_count'] ?> teams &middot; <?= (int) $au['sold_count'] ?>/<?= (int) $au['players_count'] ?> sold</div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <!-- Right: Active Auction Control Deck -->
    <div class="col-12 col-lg-8">
        <?php if (!$bundle): ?>
            <div class="hk-card p-5 text-center text-muted">Select or create an auction room on the left to start live bidding!</div>
        <?php else:
            $a = $bundle['auction'];
            $aUuid = (string) $a['uuid'];
            $cp = $bundle['current_player'];
            $ct = $bundle['current_team'];
            $teams = $bundle['teams'];
            $players = $bundle['players'];
        ?>
            <!-- Live Block -->
            <section class="hk-pub-scoreboard p-4 text-white mb-3">
                <?php if ($cp): ?>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                        <div class="d-flex align-items-center gap-3">
                            <?php if (!empty($cp['photo_path'])): ?>
                                <img src="<?= e((string) $cp['photo_path']) ?>" alt="<?= e((string) $cp['player_name']) ?>" class="rounded-circle border border-3 border-warning shadow" style="width:92px;height:92px;object-fit:cover;flex-shrink:0;">
                            <?php else: ?>
                                <div class="rounded-circle border border-3 border-warning d-flex align-items-center justify-content-center fw-bold fs-2 text-white" style="width:92px;height:92px;background:rgba(255,255,255,0.14);flex-shrink:0;"><?= e(strtoupper(mb_substr((string) $cp['player_name'], 0, 2))) ?></div>
                            <?php endif; ?>
                            <div>
                                <span class="badge bg-warning text-dark fw-bold mb-1">ON THE BLOCK &middot; <?= e((string) $cp['role_label']) ?></span>
                                <h2 class="h3 fw-bold mb-0"><?= e((string) $cp['player_name']) ?></h2>
                                <div class="small text-white-75">Base Price: &#8377;<?= number_format((float) $cp['base_price'], 0) ?></div>
                            </div>
                        </div>
                        <div class="text-end">
                            <div class="hk-auction-price" style="font-size:2.8rem;">&#8377;<?= number_format((float) $a['current_bid'], 0) ?></div>
                            <div class="small text-success fw-bold"><?= $ct ? ('Leading: ' . e((string) $ct['team_name'])) : 'No bid yet' ?></div>
                        </div>
                    </div>

                    <!-- Team Bid Buttons -->
                    <div class="row g-2 mb-3">
                        <?php foreach ($teams as $t): $rem = max(0, (float) $t['purse_total'] - (float) $t['purse_spent']); ?>
                            <div class="col-6 col-md-4">
                                <form method="post" action="/auction/<?= e($aUuid) ?>/action" class="m-0">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="action" value="bid">
                                    <input type="hidden" name="team_id" value="<?= (int) $t['id'] ?>">
                                    <input type="hidden" name="increment" value="<?= (float) $a['bid_step'] ?>">
                                    <button type="submit" class="btn w-100 text-start text-white p-2" style="background:<?= e((string) $t['color_hex']) ?>;border:1px solid rgba(255,255,255,0.25);">
                                        <div class="fw-bold small">+ BID: <?= e((string) $t['short_name']) ?></div>
                                        <div style="font-size:0.7rem;opacity:0.9;">Left: &#8377;<?= number_format($rem, 0) ?> &middot; <?= (int) $t['players_count'] ?> pl</div>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="d-flex gap-2">
                        <form method="post" action="/auction/<?= e($aUuid) ?>/action" class="m-0">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="sold">
                            <button type="submit" class="btn btn-success fw-bold px-4" onclick="if(window.HKPhase15)HKPhase15.playSound('sold');">HAMMER: SOLD!</button>
                        </form>
                        <form method="post" action="/auction/<?= e($aUuid) ?>/action" class="m-0">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="unsold">
                            <button type="submit" class="btn btn-outline-light px-3">Mark UNSOLD</button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="text-center py-2">
                        <div class="h5 fw-bold mb-1">No player currently on the block</div>
                        <div class="small text-white-75">Click "Put Live" on any pending player in the pool below.</div>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Add Teams & Players -->
            <div class="row g-3 mb-3">
                <div class="col-12 col-md-6">
                    <form method="post" action="/auction/<?= e($aUuid) ?>/teams" class="hk-card p-3 d-flex flex-column gap-2">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                        <h3 class="h6 fw-bold mb-0">Add Franchise Team</h3>
                        <input type="text" name="team_name" class="form-control form-control-sm" placeholder="Team Name" required>
                        <div class="row g-2">
                            <div class="col-4"><input type="text" name="short_name" class="form-control form-control-sm" placeholder="Code" maxlength="4"></div>
                            <div class="col-5"><input type="number" name="purse_total" class="form-control form-control-sm" value="<?= (float) $a['default_purse'] ?>" min="1000"></div>
                            <div class="col-3"><input type="color" name="color_hex" class="form-control form-control-sm form-control-color w-100" value="#0284c7"></div>
                        </div>
                        <button type="submit" class="btn hk-btn-primary btn-sm">Add Team</button>
                    </form>
                </div>
                <div class="col-12 col-md-6">
                    <form method="post" action="/auction/<?= e($aUuid) ?>/players" enctype="multipart/form-data" class="hk-card p-3 d-flex flex-column gap-2">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                        <h3 class="h6 fw-bold mb-0">Add Player to Pool</h3>
                        <input type="text" name="player_name" class="form-control form-control-sm" placeholder="Player Full Name" required>
                        <div class="row g-2">
                            <div class="col-7">
                                <select name="role_label" class="form-select form-select-sm">
                                    <option>Batter</option><option>Bowler</option><option selected>All-Rounder</option><option>Wicketkeeper</option>
                                </select>
                            </div>
                            <div class="col-5"><input type="number" name="base_price" class="form-control form-control-sm" value="5000" min="500"></div>
                        </div>
                        <input type="file" name="photo" accept="image/png,image/jpeg,image/webp" class="form-control form-control-sm" title="Player Photo (auto-cropped 400x400)">
                        <button type="submit" class="btn hk-btn-accent btn-sm">Add Player</button>
                    </form>
                </div>
            </div>

            <!-- Player Pool Table -->
            <section class="hk-card overflow-hidden">
                <div class="px-3 py-2 border-bottom bg-light fw-bold small">Player Pool (<?= count($players) ?>)</div>
                <?php if ($players === []): ?>
                    <div class="p-3 small text-muted text-center">No players added yet.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 small align-middle">
                            <thead><tr><th>Player</th><th>Role</th><th>Base</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                            <tbody>
                                <?php foreach ($players as $p): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <?php if (!empty($p['photo_path'])): ?>
                                                    <img src="<?= e((string) $p['photo_path']) ?>" alt="" class="rounded-circle border" style="width:36px;height:36px;object-fit:cover;flex-shrink:0;">
                                                <?php else: ?>
                                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold text-white" style="width:36px;height:36px;font-size:0.72rem;background:#0b1f4d;flex-shrink:0;"><?= e(strtoupper(mb_substr((string) $p['player_name'], 0, 2))) ?></span>
                                                <?php endif; ?>
                                                <div>
                                                    <div class="fw-semibold"><?= e((string) $p['player_name']) ?></div>
                                                    <form method="post" action="/auction/<?= e($aUuid) ?>/players/<?= (int) $p['id'] ?>/photo" enctype="multipart/form-data" class="d-inline-flex align-items-center gap-1 mt-1">
                                                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                                        <input type="file" name="photo" accept="image/png,image/jpeg,image/webp" class="form-control form-control-sm py-0" style="width:140px;font-size:0.65rem;" required>
                                                        <button type="submit" class="btn btn-outline-secondary btn-sm py-0 px-1" style="font-size:0.65rem;">Save</button>
                                                    </form>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-muted"><?= e((string) $p['role_label']) ?></td>
                                        <td>&#8377;<?= number_format((float) $p['base_price'], 0) ?></td>
                                        <td>
                                            <?php if ($p['status'] === 'sold'): ?>
                                                <span class="badge bg-success-subtle text-success">SOLD &middot; <?= e((string) ($p['sold_team_short'] ?? '')) ?> (&#8377;<?= number_format((float) $p['sold_price'], 0) ?>)</span>
                                            <?php elseif ($p['status'] === 'live'): ?>
                                                <span class="badge bg-warning text-dark">LIVE</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary"><?= e(strtoupper((string) $p['status'])) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($p['status'] === 'sold'): ?>
                                                <form method="post" action="/auction/<?= e($aUuid) ?>/action" class="m-0 d-inline">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                                    <input type="hidden" name="action" value="undo_sold">
                                                    <input type="hidden" name="player_id" value="<?= (int) $p['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2">Undo</button>
                                                </form>
                                            <?php elseif ($p['status'] !== 'live'): ?>
                                                <form method="post" action="/auction/<?= e($aUuid) ?>/action" class="m-0 d-inline">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                                    <input type="hidden" name="action" value="set_live">
                                                    <input type="hidden" name="player_id" value="<?= (int) $p['id'] ?>">
                                                    <button type="submit" class="btn btn-dark btn-sm py-0 px-2">Put Live</button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
</div>
