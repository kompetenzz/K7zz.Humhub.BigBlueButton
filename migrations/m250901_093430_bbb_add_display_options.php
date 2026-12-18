<?php

use k7zz\humhub\bbb\enums\Layouts;

use yii\db\Migration;

class m250901_093430_bbb_add_display_options extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $table = $this->db->getTableSchema('bbb_session', true);

        if ($table === null || !isset($table->columns['layout'])) {
            // The layouts of BBB 3, independent of the configured BBB version
            // (m261211_000000_bbb_layout_varchar turns the column into a string later)
            $in = "'" . implode("','", Layouts::values(3)) . "'";
            $this->addColumn(
                'bbb_session',
                'layout',
                "ENUM($in) NOT NULL DEFAULT '" . Layouts::CUSTOM_LAYOUT . "'"
            );
        }
    }

    public function safeDown()
    {
        $table = $this->db->getTableSchema('bbb_session', true);

        if ($table !== null && isset($table->columns['layout'])) {
            $this->dropColumn('bbb_session', 'layout');
        }
    }
}
