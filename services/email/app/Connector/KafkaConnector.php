<?php

namespace App\Connector;

use Illuminate\Queue\Connectors\ConnectorInterface;
use App\Queues\KafkaQueue;

class KafkaConnector implements ConnectorInterface
{
	public function connect(array $config)
	{
		$conf = new \RdKafka\Conf();
        $conf->set('bootstrap.servers', $config['bootstrap_servers']);
        $conf->set('group.id', $config['group_id']);
        $conf->set('auto.offset.reset', 'earliest');

        $consumer = new \RdKafka\KafkaConsumer($conf);

		return new KafkaQueue($consumer);
	}
}