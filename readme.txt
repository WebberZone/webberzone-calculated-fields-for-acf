=== WebberZone Calculated Fields for ACF ===
Contributors: webberzone, ajay
Tags: acf, calculated fields, formula, repeater, custom fields
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Calculate Advanced Custom Fields values with formulas: maths, logic, text, dates, repeaters and related posts.

== Description ==

Add a formula to any ACF field and its value is calculated when you save. Forms preview results as you type.

Requires Advanced Custom Fields or ACF PRO, 6.4 or newer.

= What you can do =

* Arithmetic and comparisons: `quantity * price`
* Repeater totals: `sum(items.amount * items.rate)`
* Conditions: `if(total > 1000, "large", "small")`
* Dates: `date_add(invoice_date, 30, "days")`
* Related posts: `sum(costs->total)`
* Amounts in words: `spell_currency(total, "Dollar", "Cent")`
* Fields in groups, clones, nested repeaters and flexible content, in any order

= The Calculated Fields screen =

Under the ACF menu, for people who can manage field groups:

* **Reference:** every function and operator, searchable, with examples.
* **Formula tester:** try a formula with sample values. Nothing is stored.
* **Check my site:** lints every formula and lists stored values that would change. Read only, and it works while the old plugin is still active.

= When the inputs are blank =

If a formula reads fields and every one of them is blank (never filled, or empty), the formula field is left as it is: what you typed or what is stored stays, an empty field stays empty, and formulas that use it read that value. You can also set such a field from code or an import with update_field() or update_sub_field(). A field's default value counts as a value. This stops amounts entered by hand, before the inputs existed, being replaced by 0.

It also applies when you clear the inputs on purpose: the last result stays. To change it, empty the result field yourself (if it is not read only), or say what blank means in the formula: `coalesce(quantity, 0) * price` gives 0. A Number field cannot be emptied by a formula, which always stores a number; in a Text field, `if(isblank(quantity), "", quantity * price)` gives an empty result.

The rule does not apply when only some inputs are blank (blank counts as 0), when a formula reads no fields, to list functions such as sum() (an empty repeater sums to 0), or to formulas using isblank(), isnumber(), coalesce(), iferror() or a comparison (or switch case) with "".

= Functions =

* Logic: if, ifs, switch, iferror, coalesce, choose, and, or, not, xor, isblank, isnumber, between, in
* Math: abs, sign, sqrt, cbrt, exp, ln, log, log10, log2, pow, mod, int, trunc, round, roundup, rounddown, ceil, floor, mround, clamp, fact, gcd, lcm, hypot, degrees, radians, pi, e and all trigonometric functions
* Lists: sum, product, average, median, mode, min, max, count, counta, countblank, countif, sumif, averageif, minif, maxif, stdev, stdevp, var, varp, large, small, first, last, nth, join, unique, sumproduct, weighted_average, row_number, running_total
* Text: concat, upper, lower, proper, trim, left, right, mid, len, replace, substitute, contains, startswith, endswith, find, repeat, pad_left, pad_right, text, number_format, value, words, spell_currency, label
* Dates: today, now, date, year, month, day, hour, minute, second, weekday, weeknum, quarter, dayofyear, date_add, date_diff, days, age, eomonth, start_of_month, networkdays, workday, date_format, is_weekend
* Money: percent, percent_of, percent_change, margin, markup, add_tax, remove_tax, discount, pmt, fv, pv, npv

= Moving from Calculated Fields for ACF =

Your `formula` and `Read only` settings are used as they are, and stored values do not change until an object is saved.

1. Install and activate this plugin. It stands by while the old plugin is active.
2. Under ACF > Calculated Fields, use "Check my site" (or run `wp wzcf check`) to list formula problems and values that would change.
3. Deactivate Calculated Fields for ACF.

Intentional differences:

* Comparisons bind more loosely than arithmetic: `a > b + 1` means `a > (b + 1)`, not `(a > b) + 1`.
* A single `=` compares; it no longer assigns.
* Decimals and parentheses work inside `sum()` and the other list functions, and names outside the repeater can be used there.
* Field order no longer matters.
* Blank values count as 0 instead of causing an error. Empty lists give 0.
* As before, a repeater row that cannot be calculated counts as 0 in `sum()` and `average()`, is ignored by `max()` and makes `min()` 0. The one difference: the old plugin could also lose the rest of the formula around such a `min()`.
* When something a formula needs cannot be read, such as a private related post, the stored value is kept and the reason logged.
* `count(field)` counts values instead of returning the field.
* Very small or very large totals (below 0.0001 or from 1E+14) are no longer lost.
* Totals used inside a larger sum are no longer first rounded to 14 digits.
* Results that are not finite numbers are stored as 0.
* Trigonometric and other function names are not case sensitive.
* A field whose name is also a function, followed directly by an opening parenthesis, is read as the function.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install the zip from the Plugins screen.
2. Activate it.
3. Edit an ACF field and enter a formula.

== Frequently Asked Questions ==

= When is a value calculated? =

When the object is saved, and after `update_field()` or `update_sub_field()`. Viewing a post never changes it.

= Which forms are not previewed or recalculated? =

In the block editor, previewing unsaved changes does not recalculate meta box fields; save first. Blocks that store values in post meta are calculated when the post is saved, not while editing.

= Does the preview work for visitors using acf_form()? =

Yes, except for formulas that need data from the server, which show "Calculated on save".

= What happens if I delete the plugin? =

Field settings and stored values are left alone.

== Changelog ==

= 1.0.1 =

Release date: 29 December 2026

**Fixed**

* Relationship fields, date pickers, and other ACF controls failed to initialize on some edit screens.

= 1.0.0 =

Release date: 26 December 2026

* Feature: First release.

= Earlier versions =

For the changelog of earlier versions, please refer to the [releases page on GitHub](https://github.com/WebberZone/webberzone-calculated-fields-for-acf/releases).

== Upgrade Notice ==

= 1.0.1 =
Fixes a JavaScript error that could prevent ACF form controls from loading. Update recommended.
