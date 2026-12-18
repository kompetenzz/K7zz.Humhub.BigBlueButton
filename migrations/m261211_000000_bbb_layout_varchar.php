<?php

use yii\db\Migration;

/**
 * Turns bbb_session.layout from an ENUM of the BBB 3 layouts into a string,
 * so the layouts of BBB 4 (UNIFIED_LAYOUT, CAMERAS_ONLY, ...) can be stored as well.
 */
class m261211_000000_bbb_layout_varchar extends Migration
{
    public function safeUp()
    {
        $table = $this->db->getTableSchema('bbb_session', true);

        if ($table !== null && isset($table->columns['layout'])) {
            $this->alterColumn('bbb_session', 'layout', $this->string(32)->notNull()->defaultValue('CUSTOM_LAYOUT'));
        }
    }

    public function safeDown()
    {
        $table = $this->db->getTableSchema('bbb_session', true);

        if ($table !== null && isset($table->columns['layout'])) {
            $v3 = ['CUSTOM_LAYOUT', 'SMART_LAYOUT', 'PRESENTATION_FOCUS', 'VIDEO_FOCUS'];
            $this->update('bbb_session', ['layout' => 'CUSTOM_LAYOUT'], ['not in', 'layout', $v3]);
            $this->alterColumn('bbb_session', 'layout', "ENUM('" . implode("','", $v3) . "') NOT NULL DEFAULT 'CUSTOM_LAYOUT'");
        }
    }
}
