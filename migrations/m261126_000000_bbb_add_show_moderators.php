<?php

use yii\db\Migration;

class m261126_000000_bbb_add_show_moderators extends Migration
{
    public function safeUp()
    {
        $table = $this->db->getTableSchema('bbb_session', true);

        if ($table !== null && !isset($table->columns['show_moderators'])) {
            $this->addColumn('bbb_session', 'show_moderators', $this->boolean()->notNull()->defaultValue(false));
        }
    }

    public function safeDown()
    {
        $table = $this->db->getTableSchema('bbb_session', true);

        if ($table !== null && isset($table->columns['show_moderators'])) {
            $this->dropColumn('bbb_session', 'show_moderators');
        }
    }
}
