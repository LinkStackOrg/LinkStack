<script>
// Lay out runs of exactly four social buttons as 4 or 2 x 2 instead of 3 + 1
(function () {
  var run = [];
  function close() {
    if (run.length === 4) run.forEach(function (el) { el.classList.add('in-four'); });
    run = [];
  }
  document.querySelectorAll('.column > *').forEach(function (el) {
    if (el.matches('script, style')) return;
    var social = el.matches('.button-entrance') && el.querySelector(':scope > .button:not(.button-whatsapp, .button-default, .button-custom, .button-custom_website)');
    social ? run.push(el) : close();
  });
  close();
})();
</script>
