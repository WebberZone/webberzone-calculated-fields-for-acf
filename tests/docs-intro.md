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
