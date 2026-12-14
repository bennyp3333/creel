<?php
/**
 * Upgrade_Step interface.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * One numbered upgrade step: it brings a journal's stored data from one data version to the next,
 * one record at a time. Upgrades runs it: in order, in batches, in the background for a big
 * journal, and again from where it stopped after a failure.
 *
 * A step is listed in Upgrades::steps() under the data version it brings the journal to. Each step
 * gets an integration test that starts from data in the old shape: it leaves the journal at the
 * version before (Journal_Test_Case::journal_at_data_version()), writes the old shape, loads a
 * page and runs the background jobs, then reads the journal back through the data layer.
 *
 * A step changes data through the module that owns it, as everything in creel does: a step over
 * catches calls Catches, which gains whatever it needs to rewrite the old shape. While a big step
 * goes on in the background, the rest of creel runs with some records in the old shape and some in
 * the new, so the code that reads them copes with both until the step is done.
 */
interface Upgrade_Step {

	/**
	 * How many records the step goes through, for the progress notice. Asked once, as the step starts.
	 */
	public function count(): int;

	/**
	 * The next records to upgrade.
	 *
	 * @param int $after The last record upgraded, or 0 to start.
	 * @param int $limit The most to give.
	 * @return int[] Up to $limit record IDs above $after, lowest first; none once every record is done.
	 */
	public function records_after( int $after, int $limit ): array;

	/**
	 * Upgrades one record. A record may be upgraded again, after a failure or by a step that's
	 * started over, and one the angler added meanwhile is already in the new shape, so a record in
	 * the new shape is left as it is.
	 *
	 * @param int $record The record's ID.
	 * @throws \Throwable When the record can't be upgraded. The message says why, to the angler.
	 */
	public function upgrade( int $record ): void;

	/**
	 * How far the step has got, as the progress notice says it, such as "120 of 312 catches".
	 *
	 * @param int $done  How many records are done.
	 * @param int $total How many there are.
	 */
	public function progress( int $done, int $total ): string;

	/**
	 * A record as the failure notice names it, such as the catch "Walleye · 20 in" (ID 42).
	 *
	 * @param int $record The record's ID.
	 */
	public function record_name( int $record ): string;
}
