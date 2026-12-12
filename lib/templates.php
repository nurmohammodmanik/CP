<?php
// Suspended-page + default-web-page templates.
// Root edits them on the Templates page; they are stored as real files in
// files/templates/suspended.html and files/templates/default.html.
// {{domain}} and {{username}} are replaced when a page is shown.
// Suspended accounts show the suspended template; new accounts show the
// default page template (their public_html/index.html is seeded from it
// when the home path is writable — see account creation).
function templates_dir(): string { return __DIR__ . '/../files/templates'; }

function default_suspended_html(): string
{
    return <<<'HTML'
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8">
<title>Account Suspended</title>
<style>body{font-family:Arial,sans-serif;background:#f4f4f4;color:#333;text-align:center;padding:80px 20px}h1{color:#b00}.box{background:#fff;max-width:560px;margin:0 auto;padding:40px;border-radius:8px;box-shadow:0 2px 10px rgba(0,0,0,.1)}</style>
</head><body><div class="box">
<h1>Account Suspended</h1>
<p>The hosting account for <strong>{{domain}}</strong> has been suspended.</p>
<p>Please contact your hosting provider for more information.</p>
</div></body></html>
HTML;
}

function default_webpage_html(): string
{
    return <<<'HTML'
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8">
<title>Welcome — {{domain}}</title>
<style>body{font-family:Arial,sans-serif;background:#f4f4f4;color:#333;text-align:center;padding:80px 20px}h1{color:#0f6cbf}.box{background:#fff;max-width:560px;margin:0 auto;padding:40px;border-radius:8px;box-shadow:0 2px 10px rgba(0,0,0,.1)}</style>
</head><body><div class="box">
<h1>Welcome to {{domain}}</h1>
<p>This is the default web page for this account.</p>
<p>If you are the site owner, upload your website files to <code>public_html</code>.</p>
</div></body></html>
HTML;
}

/** Create template files with defaults if they do not exist yet. */
function ensure_templates(): void
{
    $dir = templates_dir();
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    if (!is_file($dir . '/suspended.html')) file_put_contents($dir . '/suspended.html', default_suspended_html());
    if (!is_file($dir . '/default.html')) file_put_contents($dir . '/default.html', default_webpage_html());
}

function template_get(string $name): string
{
    ensure_templates();
    $f = templates_dir() . '/' . ($name === 'suspended' ? 'suspended.html' : 'default.html');
    return (string)file_get_contents($f);
}

function template_save(string $name, string $html): bool
{
    ensure_templates();
    $f = templates_dir() . '/' . ($name === 'suspended' ? 'suspended.html' : 'default.html');
    return file_put_contents($f, $html) !== false;
}

function template_restore(string $name): bool
{
    return template_save($name, $name === 'suspended' ? default_suspended_html() : default_webpage_html());
}

/** Render a template with {{domain}} / {{username}} replaced. */
function template_render(string $name, string $domain = '', string $username = ''): string
{
    $html = template_get($name);
    return str_replace(['{{domain}}', '{{username}}'], [h($domain), h($username)], $html);
}
