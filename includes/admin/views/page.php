<?php
/**
 * The Calculated Fields screen.
 *
 * @package WebberZone_Calculated_Fields
 *
 * @var array $strings Function descriptions and examples.
 * @var \WebberZone\Calculated_Fields\Engine\Functions $functions Functions.
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

$wzcf_operators = array(
	'+ - * / ^'                           => array( __( 'Arithmetic. ^ is a power and works right to left.', 'webberzone-calculated-fields-for-acf' ), '2 ^ 3 ^ 2  =>  512' ),
	'%'                                   => array( __( 'Remainder of whole numbers.', 'webberzone-calculated-fields-for-acf' ), '7 % 3  =>  1' ),
	'2a, 2(a+1)'                          => array( __( 'A number written against a name or bracket multiplies.', 'webberzone-calculated-fields-for-acf' ), '2(3 + 1)  =>  8' ),
	'&'                                   => array( __( 'Joins text.', 'webberzone-calculated-fields-for-acf' ), '"INV-" & 42  =>  "INV-42"' ),
	'== = != <> > < >= <='                => array( __( 'Comparisons, giving 1 or 0.', 'webberzone-calculated-fields-for-acf' ), '5 >= 3  =>  1' ),
	'and or not && ||'                    => array( __( 'Logic.', 'webberzone-calculated-fields-for-acf' ), '1 and not 0  =>  1' ),
	'group.field parent.field rows.field' => array( __( 'Fields in groups, containing rows and repeater columns.', 'webberzone-calculated-fields-for-acf' ), 'sum(rows.amount)' ),
	'relationship->field'                 => array( __( 'A field of a related post.', 'webberzone-calculated-fields-for-acf' ), 'sum(client->rate)' ),
	'post.title option.field {my-field}'  => array( __( 'The current post, an options page, and names with special characters.', 'webberzone-calculated-fields-for-acf' ), '{unit-price} * option.tax_rate' ),
);
?>
<div class="wrap wzcf-page">
	<h1><?php esc_html_e( 'Calculated Fields', 'webberzone-calculated-fields-for-acf' ); ?></h1>
	<p>
		<a href="#wzcf-tester"><?php esc_html_e( 'Formula tester', 'webberzone-calculated-fields-for-acf' ); ?></a> |
		<a href="#wzcf-check"><?php esc_html_e( 'Check my site', 'webberzone-calculated-fields-for-acf' ); ?></a> |
		<a href="#wzcf-reference"><?php esc_html_e( 'Reference', 'webberzone-calculated-fields-for-acf' ); ?></a>
	</p>

	<h2 id="wzcf-tester"><?php esc_html_e( 'Formula tester', 'webberzone-calculated-fields-for-acf' ); ?></h2>
	<p><?php esc_html_e( 'Try a formula with sample values. Nothing is stored. Related posts and options pages are not available here. A field whose inputs are all blank is left as it is, but the tester shows the calculated result, such as 0.', 'webberzone-calculated-fields-for-acf' ); ?></p>
	<form id="wzcf-test">
		<p><label for="wzcf-formula"><?php esc_html_e( 'Formula', 'webberzone-calculated-fields-for-acf' ); ?></label><br>
		<textarea id="wzcf-formula" class="large-text code" rows="2" required>quantity * price</textarea></p>
		<p><label for="wzcf-values"><?php esc_html_e( 'Sample values: one "name = value" per line, or a JSON object for repeaters and groups.', 'webberzone-calculated-fields-for-acf' ); ?></label><br>
		<textarea id="wzcf-values" class="large-text code" rows="4">quantity = 3
price = 10</textarea></p>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Calculate', 'webberzone-calculated-fields-for-acf' ); ?></button></p>
		<p class="wzcf-output" role="status"></p>
	</form>

	<h2 id="wzcf-check"><?php esc_html_e( 'Check my site', 'webberzone-calculated-fields-for-acf' ); ?></h2>
	<p><?php esc_html_e( 'Checks every formula, then compares stored values with recalculated ones. It changes nothing. Keep this page open until it finishes.', 'webberzone-calculated-fields-for-acf' ); ?></p>
	<p><button type="button" class="button" id="wzcf-run-check"><?php esc_html_e( 'Run check', 'webberzone-calculated-fields-for-acf' ); ?></button></p>
	<p class="wzcf-status" role="status"></p>
	<ul class="wzcf-problems"></ul>
	<table class="widefat striped wzcf-differences" hidden>
		<thead><tr>
			<th><?php esc_html_e( 'Object', 'webberzone-calculated-fields-for-acf' ); ?></th>
			<th><?php esc_html_e( 'Field', 'webberzone-calculated-fields-for-acf' ); ?></th>
			<th><?php esc_html_e( 'Stored', 'webberzone-calculated-fields-for-acf' ); ?></th>
			<th><?php esc_html_e( 'Recalculated', 'webberzone-calculated-fields-for-acf' ); ?></th>
		</tr></thead>
		<tbody></tbody>
	</table>

	<h2 id="wzcf-reference"><?php esc_html_e( 'Reference', 'webberzone-calculated-fields-for-acf' ); ?></h2>
	<p><label for="wzcf-search"><?php esc_html_e( 'Search functions and operators', 'webberzone-calculated-fields-for-acf' ); ?></label>
	<input type="search" id="wzcf-search" class="regular-text"></p>
	<table class="widefat striped wzcf-reference">
		<thead><tr>
			<th><?php esc_html_e( 'Function or operator', 'webberzone-calculated-fields-for-acf' ); ?></th>
			<th><?php esc_html_e( 'What it does', 'webberzone-calculated-fields-for-acf' ); ?></th>
			<th><?php esc_html_e( 'Example', 'webberzone-calculated-fields-for-acf' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $wzcf_operators as $wzcf_usage => list( $wzcf_text, $wzcf_example ) ) : ?>
			<tr><td><code><?php echo esc_html( $wzcf_usage ); ?></code></td><td><?php echo esc_html( $wzcf_text ); ?></td><td><code><?php echo esc_html( $wzcf_example ); ?></code></td></tr>
		<?php endforeach; ?>
		<?php foreach ( $functions->names() as $wzcf_name ) : ?>
			<?php $wzcf_spec = $functions->get( $wzcf_name ); ?>
			<tr>
				<td><code><?php echo esc_html( $wzcf_spec['usage'] ); ?></code></td>
				<td><?php echo esc_html( $strings[ $wzcf_name ][0] ?? $wzcf_spec['description'] ); ?></td>
				<td><code><?php echo esc_html( $strings[ $wzcf_name ][1] ?? '' ); ?></code></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</div>
