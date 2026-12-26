---
title: Formula reference
description: Every function and way of referring to fields in WebberZone Calculated Fields for ACF.
permalink: /formulas/
---

<div class="home-section" markdown="1">

# Formula reference

Enter a formula in the **Formula** setting of any ACF field. The result is stored in that field when the object is saved.

## Referring to fields

| Write | Means |
|---|---|
| `quantity` | The field named `quantity` beside this one |
| `{unit-price}` | A name with hyphens, spaces or a leading digit |
| `group.field` or `group_field` | A field inside a group |
| `parent.field` or `parent_field` | From inside a group or repeater row, a field one level out |
| `rows.field` | A column of the repeater `rows`, inside a list function such as `sum()` |
| `relationship->field` | A field of the post chosen in a relationship or post object field |
| `relationship->post_title` | Also `->ID`, `->post_date` and `->permalink` |
| `post.id`, `post.title`, `post.date`, `post.author` | The current post (`author` is the user ID) |
| `option.field` | A field on an ACF options page |

Inside a list function, a bare name is looked up in the repeater row first and then beside the formula, so `sum(rows.amount * exchange_rate)` works.

Several related posts give a list, so use `sum(costs->total)`. A related post is read only if it is publicly viewable or the current user can read it; otherwise the field keeps its stored value. WP-CLI reads all posts.

## Operators

From the tightest binding: `^` (right to left), unary `-`, `*` `/` `%` and implied multiplication (`2a`, `2(a+1)`), `+` `-`, `&` (join text), `==` `=` `!=` `<>` `>` `<` `>=` `<=`, `not`, `and` `&&`, `or` `||`.

`%` works on whole numbers. Comparisons give 1 or 0. Text goes in single or double quotes. `true` and `false` are 1 and 0. `pi` and `e` are constants unless a field has that name.

## Results

- A formula that cannot be calculated (syntax error, unknown name, division by zero, circular reference) gives 0, or an empty value for date and time fields. `iferror()` supplies another value.
- A repeater row that cannot be calculated counts as 0 in `sum()` and `average()`, still counts in `count()`, is ignored by `max()` and makes `min()` 0. In other list functions the error applies to the whole result. Use `iferror()` inside the function to choose a value per row.
- If something needed is unavailable (an unreadable related post, a failing custom function, a size or time limit), the stored value is kept and the reason logged.
- Blank or non-numeric values count as 0 in calculations.
- Nothing is rounded unless you ask: use `round()` or the field's **Decimals** setting.
- Number and range fields store a number; true/false fields 1 or 0; date, date time and time pickers their ACF formats; other fields text.
- `today()` and `now()` use the site timezone and are fixed at the last save.

## Related posts

A related post that no longer exists is skipped. Saving a related post does not recalculate the posts that total it; they update when next saved, or with `wp wzcf recalculate`.

## Custom functions

```php
add_filter(
	'wzcf_functions',
	function ( $functions ) {
		$functions['double'] = array(
			'callback' => function ( $x ) {
				return 2 * (float) $x;
			},
			'min'      => 1,
			'max'      => 1,
		);
		return $functions;
	}
);
```

Previews of custom functions are calculated on the server unless a matching JavaScript function is registered with `wzcfRegisterFunction( 'double', ( x ) => 2 * x );`.

## WP-CLI

- `wp wzcf check` lints every formula and compares stored values with recalculated ones. It changes nothing.
- `wp wzcf recalculate [--post_type=<type>] [--post_id=<id>] [--dry-run]` recalculates and stores.

## Blank inputs

If every field a formula reads is blank, the formula field keeps its submitted or stored value (an empty one stays empty) and nothing is written. `update_field()` and `update_sub_field()` can set such a field directly. The formula tester does not apply this rule and shows the calculated result. This also holds after clearing the inputs on purpose. To change the result then, say what blank means: `coalesce(quantity, 0) * price` gives 0. A number field always stores a number; in a text field, `if(isblank(quantity), "", quantity * price)` gives an empty result. The rule does not apply to partly blank inputs, formulas without fields, list functions, or formulas using `isblank`, `isnumber`, `coalesce`, `iferror` or a comparison (or `switch` case) with `""`.

## Logic functions

| Signature | What it does | Example |
|---|---|---|
| `if(condition, then, else)` | Returns then when the condition is true, otherwise else (blank when omitted). | `if(qty > 2, "yes", "no")` gives `"yes"` |
| `ifs(cond1, value1, cond2, value2, ...)` | Returns the value after the first true condition. A final single argument is the fallback. | `ifs(qty > 5, "a", qty > 2, "b", "c")` gives `"b"` |
| `switch(value, case1, result1, ..., default)` | Returns the result of the first case equal to the value. | `switch(qty, 1, "one", 3, "three", "other")` gives `"three"` |
| `iferror(value, fallback)` | Returns the fallback when the value cannot be calculated. | `sum(iferror(rows.a / rows.zero, 0))` gives `0` |
| `coalesce(a, b, ...)` | Returns the first argument that is not blank. | `coalesce(blank, "", qty)` gives `"3"` |
| `choose(index, a, b, ...)` | Returns the argument at the 1-based index. | `choose(2, "a", "b")` gives `"b"` |
| `and(a, b, ...)` | True when every value is true. | `and(1, 1, 0)` gives `false` |
| `or(a, b, ...)` | True when any value is true. | `or(0, 0, 1)` gives `true` |
| `not(a)` | Reverses a true or false value. | `not (qty > 9)` gives `true` |
| `xor(a, b, ...)` | True when an odd number of values are true. | `xor(1, 1, 1)` gives `true` |
| `isblank(a)` | True when the value is blank. | `isblank(blank)` gives `true` |
| `isnumber(a)` | True when the value is a number. | `isnumber("1.5")` gives `true` |
| `between(x, low, high)` | True when x lies from low to high inclusive. | `between(qty, 1, 3)` gives `true` |
| `in(x, a, b, ...)` | True when x equals any of the values. | `in(qty, 1, 2, 3)` gives `true` |

## Math functions

| Signature | What it does | Example |
|---|---|---|
| `abs(x)` | Absolute value. | `abs(-3)` gives `3` |
| `sign(x)` | -1, 0 or 1. | `sign(-9)` gives `-1` |
| `sqrt(x)` | Square root. | `sqrt(16)` gives `4` |
| `cbrt(x)` | Cube root. | `cbrt(-27)` gives `-3` |
| `exp(x)` | e to the power of x. | `exp(0)` gives `1` |
| `ln(x)` | Natural logarithm. | `ln(e)` gives `1` |
| `log(x, base)` | Logarithm; natural when no base is given. | `log(e)` gives `1` |
| `log10(x)` | Base 10 logarithm. | `log10(1000)` gives `3` |
| `log2(x)` | Base 2 logarithm. | `log2(8)` gives `3` |
| `pow(x, y)` | x to the power of y. | `pow(2, 10)` gives `1024` |
| `mod(x, y)` | Remainder with the sign of y; works with decimals. | `mod(-7, 3)` gives `2` |
| `int(x)` | Rounds down to a whole number. | `int(-1.5)` gives `-2` |
| `trunc(x, places)` | Cuts off decimals. | `trunc(-1.57, 1)` gives `-1.5` |
| `round(x, places)` | Rounds half away from zero. | `round(2.675, 2)` gives `2.68` |
| `roundup(x, places)` | Rounds away from zero. | `roundup(1.201, 1)` gives `1.3` |
| `rounddown(x, places)` | Rounds towards zero. | `rounddown(1.299, 2)` gives `1.29` |
| `ceil(x, step)` | Rounds up, optionally to a multiple of step. | `ceil(1.2)` gives `2` |
| `floor(x, step)` | Rounds down, optionally to a multiple of step. | `floor(-1.2)` gives `-2` |
| `mround(x, multiple)` | Rounds to the nearest multiple. | `mround(17, 5)` gives `15` |
| `clamp(x, low, high)` | Keeps x within a range. | `clamp(12, 0, 10)` gives `10` |
| `fact(n)` | Factorial of n (up to 170). | `fact(5)` gives `120` |
| `gcd(a, b, ...)` | Greatest common divisor. | `gcd(12, 18)` gives `6` |
| `lcm(a, b, ...)` | Least common multiple. | `lcm(4, 6)` gives `12` |
| `hypot(x, y)` | Length of the hypotenuse. | `hypot(3, 4)` gives `5` |
| `degrees(radians)` | Radians to degrees. | `degrees(pi)` gives `180` |
| `radians(degrees)` | Degrees to radians. | `radians(180)` gives `3.141592653589793` |
| `pi()` | The constant pi. | `pi()` gives `3.141592653589793` |
| `e()` | The constant e. | `e()` gives `2.718281828459045` |
| `sin(x)` | Sine (radians). | `sin(0)` gives `0` |
| `cos(x)` | Cosine. | `cos(0)` gives `1` |
| `tan(x)` | Tangent. | `tan(0)` gives `0` |
| `cot(x)` | Cotangent. | `cot(1)` gives `0.6420926159343306` |
| `sec(x)` | Secant. | `sec(0)` gives `1` |
| `csc(x)` | Cosecant. | `csc(1)` gives `1.1883951057781212` |
| `asin(x)` | Inverse sine. Also arcsin. | `asin(1)` gives `1.5707963267948966` |
| `acos(x)` | Inverse cosine. Also arccos. | `acos(1)` gives `0` |
| `atan(x)` | Inverse tangent. Also arctan. | `atan(1)` gives `0.7853981633974483` |
| `atan2(y, x)` | Angle of the point (x, y). | `atan2(1, 1)` gives `0.7853981633974483` |
| `acot(x)` | Inverse cotangent. | `acot(1)` gives `0.7853981633974483` |
| `asec(x)` | Inverse secant. | `asec(1)` gives `0` |
| `acsc(x)` | Inverse cosecant. | `acsc(1)` gives `1.5707963267948966` |
| `sinh(x)` | Hyperbolic sine. | `sinh(0)` gives `0` |
| `cosh(x)` | Hyperbolic cosine. | `cosh(0)` gives `1` |
| `tanh(x)` | Hyperbolic tangent. | `tanh(0)` gives `0` |
| `asinh(x)` | Inverse hyperbolic sine. Also arcsinh. | `asinh(0)` gives `0` |
| `acosh(x)` | Inverse hyperbolic cosine. Also arccosh. | `acosh(1)` gives `0` |
| `atanh(x)` | Inverse hyperbolic tangent. Also arctanh. | `atanh(0)` gives `0` |

## Lists functions

| Signature | What it does | Example |
|---|---|---|
| `sum(a, b, ...)` | Adds the values. | `sum(rows.a)` gives `6` |
| `product(a, b, ...)` | Multiplies the values. | `product(2, 3, 4)` gives `24` |
| `average(a, b, ...)` | Sum divided by the number of values or rows. | `average(rows.a)` gives `3` |
| `avg(a, b, ...)` | Same as average. | `avg(2, 4)` gives `3` |
| `median(a, b, ...)` | Middle value. | `median(5, 1, 3)` gives `3` |
| `mode(a, b, ...)` | Most frequent value. | `mode(1, 2, 2, 3)` gives `2` |
| `min(a, b, ...)` | Smallest value. | `min(rows.a)` gives `2` |
| `max(a, b, ...)` | Largest value. | `max(rows.a)` gives `4` |
| `count(a, b, ...)` | Number of values or rows, blanks included. | `count(rows.a)` gives `2` |
| `counta(a, b, ...)` | Number of values that are not blank. | `counta(1, "", "a")` gives `2` |
| `countblank(a, b, ...)` | Number of blank values. | `countblank(1, "", "a")` gives `1` |
| `countif(condition)` | Number of true conditions, for example countif(rows.qty > 5). | `countif(rows.a > 2)` gives `1` |
| `sumif(values, condition)` | Adds values where the condition is true. | `sumif(rows.a, rows.paid)` gives `2` |
| `averageif(values, condition)` | Averages values where the condition is true. | `averageif(rows.a, rows.a > 0)` gives `3` |
| `minif(values, condition)` | Smallest value where the condition is true. | `minif(rows.a, rows.a > 2)` gives `4` |
| `maxif(values, condition)` | Largest value where the condition is true. | `maxif(rows.a, rows.a < 3)` gives `2` |
| `stdev(a, b, ...)` | Sample standard deviation. | `stdev(2, 4, 4, 4, 5, 5, 7, 9)` gives `2.138089935299395` |
| `stdevp(a, b, ...)` | Population standard deviation. | `stdevp(2, 4, 4, 4, 5, 5, 7, 9)` gives `2` |
| `var(a, b, ...)` | Sample variance. | `var(1, 2, 3, 4)` gives `1.6666666666666667` |
| `varp(a, b, ...)` | Population variance. | `varp(1, 2, 3, 4)` gives `1.25` |
| `large(values, k)` | k-th largest value. | `large(rows.a, 1)` gives `4` |
| `small(values, k)` | k-th smallest value. | `small(rows.a, 1)` gives `2` |
| `first(values)` | First value. | `first(rows.name)` gives `"Ann"` |
| `last(values)` | Last value. | `last(rows.name)` gives `"Bob"` |
| `nth(values, n)` | Value at the 1-based position n. | `nth(rows.name, 2)` gives `"Bob"` |
| `join(values, separator)` | Joins values as text. The separator defaults to a comma and space. | `join(rows.name)` gives `"Ann, Bob"` |
| `unique(values)` | Removes repeated values. | `join(unique(rows.a, rows.a), "-")` gives `"2-4"` |
| `sumproduct(list1, list2, ...)` | Multiplies lists item by item and adds the results. | `sumproduct(rows.a, rows.b)` gives `26` |
| `weighted_average(values, weights)` | Average of values weighted by weights. | `weighted_average(rows.a, rows.b)` gives `3.25` |
| `row_number()` | Number of the current repeater row, from 1. | `row_number()` in a repeater row field |
| `running_total(x)` | Sum of x over the repeater rows up to the current one. | `running_total(amount)` in a repeater row field |

## Text functions

| Signature | What it does | Example |
|---|---|---|
| `concat(a, b, ...)` | Joins values as text. | `concat("a", 1, rows.name)` gives `"a1AnnBob"` |
| `upper(text)` | Upper case. | `upper("abc")` gives `"ABC"` |
| `lower(text)` | Lower case. | `lower("ABC")` gives `"abc"` |
| `proper(text)` | Capitalises each word. | `proper("hello o'neil smith-jones")` gives `"Hello O'neil Smith-Jones"` |
| `trim(text)` | Removes leading and trailing spaces. | `trim("  a b  ")` gives `"a b"` |
| `left(text, n)` | First n characters. | `left("hello", 2)` gives `"he"` |
| `right(text, n)` | Last n characters. | `right("hello", 3)` gives `"llo"` |
| `mid(text, start, length)` | Characters from a 1-based position. | `mid("hello", 2, 3)` gives `"ell"` |
| `len(text)` | Number of characters. | `len("héllo")` gives `5` |
| `replace(text, start, length, new)` | Replaces characters by position. | `replace("hello", 2, 3, "ipp")` gives `"hippo"` |
| `substitute(text, old, new, instance)` | Replaces text that matches. | `substitute("a-b-c", "-", "+")` gives `"a+b+c"` |
| `contains(text, search)` | True when text contains search, ignoring case. | `contains("Hello", "ELL")` gives `true` |
| `startswith(text, search)` | True when text starts with search, ignoring case. | `startswith("Hello", "he")` gives `true` |
| `endswith(text, search)` | True when text ends with search, ignoring case. | `endswith("Hello", "LO")` gives `true` |
| `find(search, text, start)` | 1-based position of search in text, 0 when absent. | `find("l", "hello")` gives `3` |
| `repeat(text, times)` | Repeats text. | `repeat("ab", 3)` gives `"ababab"` |
| `pad_left(text, length, pad)` | Pads the start to a length. | `pad_left("7", 3, "0")` gives `"007"` |
| `pad_right(text, length, pad)` | Pads the end to a length. | `pad_right("7", 3, "*")` gives `"7**"` |
| `text(number, "#,##0.00")` | Formats a number with a pattern of 0, #, comma, point and %. | `text(1234.5, "#,##0.00")` gives `"1,234.50"` |
| `number_format(number, decimals, point, thousands)` | Formats a number with separators. | `number_format(1234567.891)` gives `"1,234,567.89"` |
| `value(text)` | Reads a number from text such as "1,234.50" or "12%". | `value("$1,234.50")` gives `1234.5` |
| `words(number)` | The amount in English words, with cents as a fraction of 100. | `words(0)` gives `"zero"` |
| `spell_currency(number, major, minor, majors, minors)` | The amount in words with currency names. | `spell_currency(1.01, "Dollar", "Cent")` gives `"one Dollar and one Cent"` |
| `label(field)` | Label of a select, radio, checkbox or button group value. | `label(choice)` gives `"b"` |

## Dates functions

| Signature | What it does | Example |
|---|---|---|
| `today()` | Today in the site timezone, as of the last save. | `today()` gives `"2025-12-25"` |
| `now()` | Current date and time, as of the last save. | `now()` gives `"2025-12-25 10:30:00"` |
| `date(year, month, day)` | Builds a date. | `date(2025, 13, 1)` gives `"2026-01-01"` |
| `year(date)` | Year. | `year(d)` gives `2025` |
| `month(date)` | Month, 1 to 12. | `month(d)` gives `3` |
| `day(date)` | Day of the month. | `day(d)` gives `15` |
| `hour(datetime)` | Hour, 0 to 23. | `hour("2025-01-01 13:45:30")` gives `13` |
| `minute(datetime)` | Minute. | `minute("13:45:30")` gives `45` |
| `second(datetime)` | Second. | `second("13:45:30")` gives `30` |
| `weekday(date)` | Day of the week, 1 (Monday) to 7 (Sunday). | `weekday(d)` gives `6` |
| `weeknum(date)` | ISO week number. | `weeknum(d)` gives `11` |
| `quarter(date)` | Quarter, 1 to 4. | `quarter(d)` gives `1` |
| `dayofyear(date)` | Day of the year, from 1. | `dayofyear(d)` gives `74` |
| `date_add(date, n, unit)` | Adds days (default), weeks, months, years, hours, minutes or seconds. | `date_add(d, 1)` gives `"2025-03-16"` |
| `date_diff(from, to, unit)` | Whole units from one date to another; days by default. | `date_diff(d, "20250320")` gives `5` |
| `days(end, start)` | Calendar days from start to end. | `days("20250320", d)` gives `5` |
| `age(birthdate, on)` | Completed years, today unless a date is given. | `age("19900101")` gives `35` |
| `eomonth(date, months)` | Last day of the month, a number of months away. | `eomonth(d)` gives `"2025-03-31"` |
| `start_of_month(date, months)` | First day of the month, a number of months away. | `start_of_month(d, 1)` gives `"2025-04-01"` |
| `networkdays(start, end, holidays...)` | Monday to Friday days between two dates, inclusive. | `networkdays("20250310", "20250316")` gives `5` |
| `workday(start, n, holidays...)` | The date n working days away. | `workday("20250314", 1)` gives `"2025-03-17"` |
| `date_format(date, "j F Y")` | Formats a date with PHP date characters. | `date_format(d, "j F Y (l)")` gives `"15 March 2025 (Saturday)"` |
| `is_weekend(date)` | True on Saturday or Sunday. | `is_weekend(d)` gives `true` |

## Money functions

| Signature | What it does | Example |
|---|---|---|
| `percent(x, p)` | p percent of x. | `percent(200, 15)` gives `30` |
| `percent_of(part, whole)` | part as a percentage of whole. | `percent_of(30, 200)` gives `15` |
| `percent_change(old, new)` | Percentage change from old to new. | `percent_change(100, 125)` gives `25` |
| `margin(price, cost)` | Profit as a percentage of price. | `margin(125, 100)` gives `20` |
| `markup(price, cost)` | Profit as a percentage of cost. | `markup(125, 100)` gives `25` |
| `add_tax(amount, rate)` | Adds a percentage rate. | `add_tax(100, 18)` gives `118` |
| `remove_tax(amount, rate)` | Removes an included percentage rate. | `remove_tax(118, 18)` gives `100` |
| `discount(amount, rate)` | Takes off a percentage. | `discount(100, 10)` gives `90` |
| `pmt(rate, periods, pv, fv, type)` | Loan payment per period. | `pmt(0.01, 12, 1000)` gives `-88.84878867834166` |
| `fv(rate, periods, payment, pv, type)` | Future value. | `fv(0.01, 12, -100)` gives `1268.250301319697` |
| `pv(rate, periods, payment, fv, type)` | Present value. | `pv(0.01, 12, -100)` gives `1125.50774734846` |
| `npv(rate, values...)` | Net present value of cash flows. | `npv(0.1, 110, 121)` gives `200` |

</div>
