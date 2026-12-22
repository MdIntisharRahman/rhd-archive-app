<?php

declare(strict_types=1);

namespace OCA\RhdBridgeArchive\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version1000Date20261223000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('rhd_archive_entries')) {
			$table = $schema->createTable('rhd_archive_entries');
			$table->addColumn('id', Types::BIGINT, [
				'autoincrement' => true,
				'notnull' => true,
				'unsigned' => true,
			]);
			$table->addColumn('archive_root', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('relative_path', Types::STRING, [
				'notnull' => true,
				'length' => 1024,
			]);
			$table->addColumn('path_hash', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('file_id', Types::BIGINT, [
				'notnull' => false,
			]);
			$table->addColumn('work_mode', Types::STRING, [
				'notnull' => true,
				'length' => 24,
			]);
			$table->addColumn('project_name', Types::STRING, [
				'notnull' => false,
				'length' => 120,
			]);
			$table->addColumn('package_no', Types::STRING, [
				'notnull' => false,
				'length' => 80,
			]);
			$table->addColumn('road_zone', Types::STRING, [
				'notnull' => true,
				'length' => 120,
			]);
			$table->addColumn('road_circle', Types::STRING, [
				'notnull' => true,
				'length' => 120,
			]);
			$table->addColumn('road_division', Types::STRING, [
				'notnull' => true,
				'length' => 120,
			]);
			$table->addColumn('road_class', Types::STRING, [
				'notnull' => true,
				'length' => 16,
			]);
			$table->addColumn('road_number', Types::STRING, [
				'notnull' => true,
				'length' => 40,
			]);
			$table->addColumn('chainage_km', Types::INTEGER, [
				'notnull' => true,
			]);
			$table->addColumn('chainage_m', Types::INTEGER, [
				'notnull' => true,
			]);
			$table->addColumn('structure_type', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('phase_number', Types::INTEGER, [
				'notnull' => false,
			]);
			$table->addColumn('gps_easting', Types::STRING, [
				'notnull' => false,
				'length' => 40,
			]);
			$table->addColumn('gps_northing', Types::STRING, [
				'notnull' => false,
				'length' => 40,
			]);
			$table->addColumn('entry_year', Types::INTEGER, [
				'notnull' => false,
			]);
			$table->addColumn('drawing_no', Types::STRING, [
				'notnull' => false,
				'length' => 120,
			]);
			$table->addColumn('note_no', Types::STRING, [
				'notnull' => false,
				'length' => 120,
			]);
			$table->addColumn('struct_name', Types::STRING, [
				'notnull' => false,
				'length' => 120,
			]);
			$table->addColumn('created_by', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('created_at', Types::BIGINT, [
				'notnull' => true,
			]);
			$table->addColumn('updated_at', Types::BIGINT, [
				'notnull' => true,
			]);

			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['path_hash'], 'rhd_ae_path_hash_uniq');
			$table->addIndex(['archive_root'], 'rhd_ae_root_idx');
			$table->addIndex(['work_mode', 'project_name', 'package_no'], 'rhd_ae_mode_proj_idx');
			$table->addIndex(['road_zone', 'road_circle', 'road_division'], 'rhd_ae_geo_idx');
			$table->addIndex(['road_class', 'road_number', 'chainage_km', 'chainage_m'], 'rhd_ae_road_ch_idx');
			$table->addIndex(['structure_type'], 'rhd_ae_type_idx');
			$table->addIndex(['entry_year'], 'rhd_ae_year_idx');
			$table->addIndex(['drawing_no'], 'rhd_ae_drawing_idx');
			$table->addIndex(['note_no'], 'rhd_ae_note_idx');
			$table->addIndex(['struct_name'], 'rhd_ae_struct_name_idx');
		}

		// Admin-managed reference catalog tables
		if (!$schema->hasTable('rhd_archive_zones')) {
			$table = $schema->createTable('rhd_archive_zones');
			$table->addColumn('id', Types::BIGINT, [
				'autoincrement' => true,
				'notnull' => true,
				'unsigned' => true,
			]);
			$table->addColumn('external_id', Types::INTEGER, [
				'notnull' => false,
			]);
			$table->addColumn('code', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('name', Types::STRING, [
				'notnull' => true,
				'length' => 160,
			]);
			$table->addColumn('is_active', Types::BOOLEAN, [
				'notnull' => true,
				'default' => true,
			]);
			$table->addColumn('created_by', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('created_at', Types::BIGINT, [
				'notnull' => true,
			]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['code'], 'rhd_az_code_uniq');
			$table->addIndex(['name'], 'rhd_az_name_idx');
		}

		if (!$schema->hasTable('rhd_archive_circles')) {
			$table = $schema->createTable('rhd_archive_circles');
			$table->addColumn('id', Types::BIGINT, [
				'autoincrement' => true,
				'notnull' => true,
				'unsigned' => true,
			]);
			$table->addColumn('zone_id', Types::BIGINT, [
				'notnull' => true,
				'unsigned' => true,
			]);
			$table->addColumn('external_id', Types::INTEGER, [
				'notnull' => false,
			]);
			$table->addColumn('code', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('name', Types::STRING, [
				'notnull' => true,
				'length' => 160,
			]);
			$table->addColumn('is_active', Types::BOOLEAN, [
				'notnull' => true,
				'default' => true,
			]);
			$table->addColumn('created_by', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('created_at', Types::BIGINT, [
				'notnull' => true,
			]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['code'], 'rhd_ac_code_uniq');
			$table->addIndex(['zone_id'], 'rhd_ac_zone_idx');
		}

		if (!$schema->hasTable('rhd_archive_divisions')) {
			$table = $schema->createTable('rhd_archive_divisions');
			$table->addColumn('id', Types::BIGINT, [
				'autoincrement' => true,
				'notnull' => true,
				'unsigned' => true,
			]);
			$table->addColumn('circle_id', Types::BIGINT, [
				'notnull' => true,
				'unsigned' => true,
			]);
			$table->addColumn('external_id', Types::INTEGER, [
				'notnull' => false,
			]);
			$table->addColumn('code', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('name', Types::STRING, [
				'notnull' => true,
				'length' => 160,
			]);
			$table->addColumn('is_active', Types::BOOLEAN, [
				'notnull' => true,
				'default' => true,
			]);
			$table->addColumn('created_by', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('created_at', Types::BIGINT, [
				'notnull' => true,
			]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['code'], 'rhd_ad_code_uniq');
			$table->addIndex(['circle_id'], 'rhd_ad_circle_idx');
			$table->addIndex(['external_id'], 'rhd_ad_ext_idx');
		}

		if (!$schema->hasTable('rhd_archive_roads')) {
			$table = $schema->createTable('rhd_archive_roads');
			$table->addColumn('id', Types::BIGINT, [
				'autoincrement' => true,
				'notnull' => true,
				'unsigned' => true,
			]);
			$table->addColumn('road_class', Types::STRING, [
				'notnull' => true,
				'length' => 16,
			]);
			$table->addColumn('road_number', Types::STRING, [
				'notnull' => true,
				'length' => 40,
			]);
			$table->addColumn('road_name', Types::STRING, [
				'notnull' => false,
				'length' => 255,
			]);
			$table->addColumn('division_id', Types::BIGINT, [
				'notnull' => false,
				'unsigned' => true,
			]);
			$table->addColumn('length_km', Types::STRING, [
				'notnull' => false,
				'length' => 32,
			]);
			$table->addColumn('is_active', Types::BOOLEAN, [
				'notnull' => true,
				'default' => true,
			]);
			$table->addColumn('created_by', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('created_at', Types::BIGINT, [
				'notnull' => true,
			]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['road_class', 'road_number'], 'rhd_ar_class_num_idx');
			$table->addIndex(['division_id'], 'rhd_ar_div_idx');
		}

		if (!$schema->hasTable('rhd_archive_dropdowns')) {
			$table = $schema->createTable('rhd_archive_dropdowns');
			$table->addColumn('id', Types::BIGINT, [
				'autoincrement' => true,
				'notnull' => true,
				'unsigned' => true,
			]);
			$table->addColumn('category', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('value', Types::STRING, [
				'notnull' => true,
				'length' => 120,
			]);
			$table->addColumn('label', Types::STRING, [
				'notnull' => true,
				'length' => 160,
			]);
			$table->addColumn('sort_order', Types::INTEGER, [
				'notnull' => true,
				'default' => 0,
			]);
			$table->addColumn('is_active', Types::BOOLEAN, [
				'notnull' => true,
				'default' => true,
			]);
			$table->addColumn('created_by', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('created_at', Types::BIGINT, [
				'notnull' => true,
			]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['category', 'value'], 'rhd_add_cat_val_uniq');
			$table->addIndex(['category'], 'rhd_add_cat_idx');
		}

		return $schema;
	}
}
