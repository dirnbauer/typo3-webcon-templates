/* theme-boot (classic script, <head>): applies the stored light/dark choice before first paint.
   <f:asset.script identifier="webcon-templates-theme-boot" priority="1" data-tpl-theme-key="tpl-theme-<slug>"
   src="EXT:webcon_templates/Resources/Public/Js/theme-boot.js"/>; modules/theme.js handles the buttons. */
(function (doc) {
    var root = doc.documentElement;
    var script = doc.currentScript;
    var key = (script && script.getAttribute('data-tpl-theme-key')) || 'tpl-theme';
    var mode = 'system';
    try {
        mode = localStorage.getItem(key) || 'system';
    } catch (e) {
        // Storage blocked: follow the system setting.
    }
    if (mode !== 'light' && mode !== 'dark') mode = 'system';
    var dark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    root.setAttribute('data-tpl-theme-key', key);
    root.setAttribute('data-tpl-theme', mode);
    root.setAttribute('data-tpl-scheme', dark ? 'dark' : 'light');
    root.classList.toggle('dark', dark);
    root.style.colorScheme = dark ? 'dark' : 'light';
})(document);
