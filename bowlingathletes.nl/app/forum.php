<?php
declare(strict_types=1);

// Links kunnen naar /forum/ of naar een afzonderlijk forumsubdomein verwijzen.
function forum_url(string $path = ''): string
{
    $base = rtrim(env_value('FORUM_URL', '/forum/'), '/') . '/';
    return $base . ltrim($path, '/');
}

function forum_profile_url(int $uid): string
{
    return forum_url('member.php?action=profile&uid=' . max(0, $uid));
}

function forum_avatar_url(?string $avatar): ?string
{
    $avatar = trim((string)$avatar);
    if ($avatar === '' || preg_match('/[\x00-\x1f\x7f\\\\]/', $avatar)) return null;
    // MyBB kan een externe avatar-URL of een lokaal forum-pad opslaan.
    if (preg_match('~^https://~i', $avatar)) {
        return filter_var($avatar, FILTER_VALIDATE_URL) && strlen($avatar) < 1000 ? $avatar : null;
    }
    // Geen HTTP-, data-, protocol-relative URLs of padtraversal accepteren.
    if (str_starts_with($avatar, '/') || str_contains($avatar, '..') || preg_match('~^[a-z][a-z0-9+.-]*:~i', $avatar)) return null;
    $avatar = preg_replace('~^\./~', '', $avatar);
    $path = strtok($avatar, '?');
    if (!preg_match('~^(?:uploads/avatars/|images/)[a-zA-Z0-9_./-]+\.(?:png|jpg|jpeg|gif|webp)$~i', $path)) return null;
    return forum_url($avatar);
}

function author_display_name(array $article): string
{
    return trim((string)($article['author_name'] ?? '')) ?: 'Redactie';
}
function author_nickname(array $article): ?string
{
    $nickname = trim((string)($article['author_nickname'] ?? ''));
    return $nickname !== '' && $nickname !== author_display_name($article) ? $nickname : null;
}
function author_html(array $article): string
{
    $name = author_display_name($article);
    $nick = author_nickname($article);
    $avatar = forum_avatar_url($article['author_avatar'] ?? null);
    $uid = (int)($article['author_uid'] ?? 0);
    $profile = $uid > 0 ? forum_profile_url($uid) : '';
    $label = '<span class="author-info"><strong>' . h($name) . '</strong>';
    if ($nick !== null) $label .= '<span class="author-nick">Forum: ' . h($nick) . '</span>';
    $label .= '</span>';
    $image = $avatar !== null
        ? '<img class="author-avatar" src="' . h($avatar) . '" alt="" loading="lazy" referrerpolicy="no-referrer">'
        : '<span class="author-avatar author-placeholder" aria-hidden="true">●</span>';
    return $profile !== ''
        ? '<a class="author" href="' . h($profile) . '" aria-label="Forumprofiel van ' . h($name) . '">' . $image . $label . '</a>'
        : '<span class="author">' . $image . $label . '</span>';
}
