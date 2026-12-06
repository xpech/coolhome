<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddRoomPlanVersion extends Migration
{
    public function up()
    {
        $this->forge->addColumn('t_room', [
            'plan_version' => ['type' => 'INT', 'unsigned' => true, 'default' => 0, 'null' => false],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('t_room', 'plan_version');
    }
}
