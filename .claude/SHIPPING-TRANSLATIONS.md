# Shipping translation checker

A Claude Code agent that checks the shipping address forms for missing translations and fills them in.

For each `shipping/shipping-address-{cc}.php` it checks every language folder in `shipping/localize/{lang}/`:

- **`checkout-shipping.json`** must have every translation key the form uses.
- **`checkout.json`** must have every key in `localize/en/checkout.json` (the `country_name*` keys).

When a key is missing or empty, the agent translates the English text into that language and adds it to the JSON file.
It never changes a translation that already exists.

## Files

| File | What it is |
|---|---|
| `.claude/agents/shipping-translation-checker.md` | The agent's instructions. Edit this one. |
| `.claude/scripts/shipping-translations.php` | Helper script the agent runs to find missing keys and write the JSON. You can also run it yourself. |
| `.claude/SHIPPING-TRANSLATIONS.md` | This guide. |

All three are in the `src` submodule.

## Setup

Claude Code only finds agents in `.claude/agents/` at the folder you open it in, plus your personal
`~/.claude/agents/`. It doesn't look inside `src/.claude/` when you open a project that includes `src` as a
submodule (for example `melaraapex`). Pick one of these ways to run it.

**Option 1: open `src` itself in Claude Code (recommended)**

- In VS Code, open the `src` folder as its own window (File → Open Folder → `<project>/src`) and start Claude Code there.
- In a terminal: `cd <project>/src`, then `claude`.

The agent is found automatically. Use it by name, as shown under "Using the agent".

**Option 2: point Claude at the instructions from the main project**

In a normal Claude Code session opened at the main project (e.g. `melaraapex`), say:

```
Read src/.claude/agents/shipping-translation-checker.md and follow it for: at
```

Replace `at` with your country codes, or `all`. Claude runs the same steps and the same script, so the result is the
same; you just can't call the agent by name. For `all`, adding "split the work across agents by language" makes it faster.

**Option 3: install it just for yourself**

Copy `src/.claude/agents/shipping-translation-checker.md` into your personal agents folder
(`C:\Users\<you>\.claude\agents\` on Windows, `~/.claude/agents/` on Mac/Linux). It then shows up in every project you
open. The catch is that it's a copy: when the version in `src` changes, copy it again.

**Start a new Claude Code session after adding or changing an agent file.** Agents are loaded when a session starts.

You also need PHP. The agent uses `php` if it's on your PATH, otherwise `C:/xampp/php/php.exe`.

## Using the agent

With option 1 or 3 from Setup, ask Claude Code in plain words and name the country code(s), or "all".
With option 2, use the "Read src/.claude/agents/… and follow it for: …" wording instead.

```
use shipping-translation-checker on at
use shipping-translation-checker on jp tw
use shipping-translation-checker on all
```

The country code is the one in the file name: `shipping-address-at.php` is `at`.

Use it after you add a new shipping form, or after you add or change text in one.

The agent:

1. Lists every missing key/language pair.
2. Translates them, matching the wording each language file already uses.
3. Writes them to the JSON files.
4. Checks again until nothing is missing.

It then reports what it added and anything it couldn't translate. It also lists existing translations that look wrong,
which you can fix by hand.

**Checking "all" can mean thousands of translations** when many keys are missing. Claude may split the work across
several agents. Start with the forms you changed if you want a smaller diff to review.

**Before committing, review the diff:**

```
git -C src diff --stat -- shipping/localize
git -C src diff -- shipping/localize/de/checkout-shipping.json
```

New keys are added at the end of each file. The only removed lines should be each file's old last line, which gains a comma.

## Running the script yourself

The script finds the shipping folder relative to its own location, so it works from any folder.

Paths below are from the `src` repo root. From `melaraapex`, put `src/` in front of the script path.

### Find what's missing

```
php .claude/scripts/shipping-translations.php check                  # all forms, all languages
php .claude/scripts/shipping-translations.php check at jp            # only these forms
php .claude/scripts/shipping-translations.php check at --lang=de,ja  # only these languages
php .claude/scripts/shipping-translations.php check --out=missing.json   # save the result to a file
```

The output is JSON. The useful fields are:

| Field | Meaning |
|---|---|
| `missingCount` | Total missing entries. `0` means everything is translated. |
| `missingPerLanguage` | Missing entries per language. |
| `missing` | One `{lang, file, key, en}` per missing entry. `en` is the English text to translate. |
| `unresolvedTranslateCalls` | `translate(` calls the script couldn't read (see below). |

### Add translations

Write a JSON list like this:

```json
[
  {"lang": "de", "file": "checkout-shipping.json", "key": "zip_at", "value": "Postleitzahl"},
  {"lang": "ja", "file": "checkout.json", "key": "country_nameIN", "value": "インド"}
]
```

Then apply it:

```
php .claude/scripts/shipping-translations.php apply translations.json
```

`apply` adds the new keys at the end of each file. It keeps the file's existing format and line endings, so the diff
only shows the new lines.

It skips, and lists:
- any key that already has a value;
- any entry with an unknown language;
- any file other than `checkout-shipping.json` or `checkout.json`;
- any empty value.

Use `apply` instead of editing the JSON by hand. Hand edits usually change the escaping (`\u00df`, `\/`) across the
whole file.

## Things to know

- **It only finds missing or empty values.** A translation that exists but is wrong passes the check: English text in a
  non-English file, the wrong script (Cyrillic in `sr-latn`), or a mistranslation. The agent lists the ones it notices;
  fix them by hand.
- **Keys must be readable from the code.** The script reads calls like `translate("key", "English text")` and
  `translate("prefix_".$country, "English text")`, where `$country` is set as a plain string in the same file.
  Anything else appears in `unresolvedTranslateCalls`, for example text built with `? :`. The agent works those out by
  reading the code; if you run the script yourself, check those keys by hand.
- **English is the source.** `localize/en/checkout-shipping.json` provides the English text when it has the key.
  Otherwise the default text in the PHP file is used. If an `en` value is wrong, the translations will be wrong too.
- **`sg` is English (Singapore).** It gets the English text copied, not translated.
- **It doesn't run by itself.** It only runs when you ask Claude Code for it, or run the script yourself. Loading a page
  in the browser doesn't trigger it. `JsonTranslateCollector.php` still does its own translating when pages load locally.
