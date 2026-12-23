# Check a package list

Paste the packages from your phone to see what this reference says about each one. The check runs in this page. Your list isn't sent or saved, and it works with the network off.

<noscript><p class="risk-note">This page needs JavaScript. Without it, open a category from the contents and use your browser's find command.</p></noscript>

<form id="adl-check" hidden>
<label for="adl-check-input">Package list</label>
<textarea id="adl-check-input" rows="10" spellcheck="false" autocomplete="off" autocapitalize="off" aria-describedby="adl-check-help"></textarea>
<p id="adl-check-help">One package per line. Output from <code>pm list packages</code> works as it is, with or without its options.</p>
<div class="actions"><button type="submit">Check this list</button> <button type="reset">Clear</button></div>
</form>

<p id="adl-check-status" role="status"></p>

<div id="adl-check-results"></div>

## Get the list from a phone

Turn on USB debugging, connect the phone to a computer with ADB, then run:

```text
adb shell pm list packages -s
```

The `-s` option leaves out apps you installed yourself. It only reads the list and changes nothing on the phone.

<aside class="risk-note"><strong>Don't remove everything a group lists.</strong><p>Each classification describes one package on its own, and phones differ. Open the entry, read its warning, and learn <a href="reading-guide.html#undo-a-change">how to undo a change</a> first.</p></aside>
