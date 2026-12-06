<?php
namespace App\Controllers;
use CodeIgniter\API\ResponseTrait;
use App\Class\CDebug;
use App\Class\CUser;
use App\Class\CDevice;
use App\Class\CData;
use App\Class\CDatabase;
use App\Class\CRoomProgram;

class Api extends BaseController {
    use ResponseTrait;

	var $acl = false;
	/**
	 * Index Page for this controller.
	 *
	 * Maps to the following URL
	 * 		http://example.com/index.php/api
	 *	- or -
	 * 		http://example.com/index.php/api/index
	 *	- or -
	 * Since this controller is set as the default controller in
	 * config/routes.php, it's displayed at http://example.com/
	 *
	 * So any other public methods not prefixed with an underscore will
	 * map to /index.php/welcome/<method_name>
	 * @see https://codeigniter.com/user_guide/general/urls.html
	 */
	public function index()
	{
		CDebug::log('API : call index');
		$headers = apache_request_headers();
		if (isset($headers['CoolHomeAccount']))
		{
			$user = CUser::withEmail($headers['CoolHomeAccount']);
			if ($user)
			{
				if (isset($headers['CoolHomeDeviceId']))
				{
					$uuid = $headers['CoolHomeDeviceId'];
					$x = CDevice::forUuidAndOwner($uuid,$user->id);
					if ($x)
					{
					} else {
						$x = new CDevice();
						$x->uuid = $uuid;
						$x->owner = $user->id;
						$x->create();
					}
					$json = json_decode(file_get_contents("php://input"));
					if (isset($json->sensors))
					{
						foreach ($json->sensors as $s) {
							$d = new CData();
							$d->owner = $user->id;
							$d->room = $x->room;
							$d->device = $x->id;
							$d->sensor = $s->name;
							$d->kind = $s->kind;
							$d->value = $s->value;
							if (CData::shouldStore($d->device, $d->sensor, $d->kind, $d->value)) {
								$d->create();
							}
						}
					}
					// Etat du relais (chauffage) renvoyé par le satellite : loggué
					// uniquement lorsqu'il change (true/false -> 1/0).
					if (isset($json->heater) && CData::shouldStoreChange($x->id, 'Chauffage', 'heater', ($json->heater ? 1 : 0))) {
						$d = new CData();
						$d->owner = $user->id;
						$d->room = $x->room;
						$d->device = $x->id;
						$d->sensor = 'Chauffage';
						$d->kind = 'heater';
						$d->value = $json->heater ? 1 : 0;
						$d->create();
					}
					$heater = false;
					$duration = 0;
					if ($x->kind == "HEATER")
					{

						if ($room = $x->room())
						{
							$target = (float) $room->target();
							$heater = ($room->temp() < $target);
							CDebug::log("target " .$target);
							CDebug::log("room temp " .$room->temp());
							CDebug::log("Radiateur " .$room->info() . " : consigne ".(int)$heater);

							// Log de la consigne : uniquement lorsqu'elle change.
							if (CData::shouldStoreChange($x->id, 'Consigne', 'target', $target)) {
								$d = new CData();
								$d->owner = $user->id;
								$d->room = $x->room;
								$d->device = $x->id;
								$d->sensor = 'Consigne';
								$d->kind = 'target';
								$d->value = $target;
								$d->create();
							}
						}

					} else if ($x->kind == "FAN")
					{
						if ($room = $x->room())
						{
							$heater = ($room->hum() > $room->target('FAN'));
							CDebug::log("Fan " .$room->info() . " :  ".$heater);
						}
					} else if ($x->kind == "WATERING")
					{
						if ($room = $x->room())
						{
							$home = $room->home();
							$precipitation = $home->precipitations();

							if (false && $precipitation > 5 )
							{
								CDebug::log("precipitation : not watering");
								$heater  = false;
								$duration = 0;
							} else if ($p = $room->program('WATERING'))
							{
								$heater = $p->watering();
								$duration = ($heater ? $p->watering_duration() : 0);
							} else
							{
								CDebug::log('no watering program');
								$duration = 0;
								$heater = 0;
							}
							CDebug::log('MODE WATERING '.(int)$heater.' duration = '.$duration);
						}
					}
					return $this->setResponseFormat('json')->respond([
						'connected' => true,
						'datetime' => date('now'),
						'heater' => $heater,
						'duration' => $duration,
						'plan_version' => $this->planVersionFor($x),
						'plan' => $this->planFor($x)
					]);
				}
			} else CDebug::log('API : unknown CoolHomeAccount'. $headers['CoolHomeAccount']);
		} else {
			CDebug::log('API : no CoolHomeAccount autodetect ?');
		}
		return $this->setResponseFormat('json')->respond([
						'connected' => false,
						'datetime' => date('now')
					]);

	}

	/**
	 * Version du plan de la pièce du device (0 si non rattaché).
	 * Incrémentée côté serveur à chaque modification de la programmation.
	 */
	private function planVersionFor($x): int
	{
		if (! $x->room) return 0;
		$v = CDatabase::DB()->oneValue(
			'SELECT plan_version FROM t_room WHERE id = %d',
			(int) $x->room
		);
		return $v === false ? 0 : (int) $v;
	}

	/**
	 * Liste des créneaux de la programmation pour le kind du device.
	 * Chaque créneau : weekday (bitmask 2 << N, N=1 lundi .. 7 dimanche),
	 * start ("HH:MM") et temp (consigne).
	 */
	private function planFor($x): array
	{
		if (! $x->room) return [];
		$kind = in_array($x->kind, ['HEATER', 'FAN', 'WATERING'], true) ? $x->kind : 'HEATER';
		$plan = [];
		foreach (CRoomProgram::forRoom((int) $x->room, $kind) as $p) {
			$plan[] = [
				'weekday' => (int) $p->weekday,
				'start'   => substr((string) $p->start, 0, 5),
				'temp'    => (float) $p->temp,
			];
		}
		return $plan;
	}
}

