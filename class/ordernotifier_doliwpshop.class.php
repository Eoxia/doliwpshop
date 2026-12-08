<?php
/* Copyright (C) 2026 Eoxia
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

/**
 * \file    htdocs/custom/doliwpshop/class/ordernotifier_doliwpshop.class.php
 * \ingroup doliwpshop
 * \brief   Tells WPshop that an order changed (paid, shipped, closed, canceled).
 */

/**
 * Class OrderNotifierDoliWPshop
 *
 * WPshop sends the customer emails ("Payment received", "Order shipped", "Order canceled")
 * when it sees the change in Dolibarr. The triggers queue the changed orders, and WordPress
 * is called at the end of the request: the triggers run before the database commit, so
 * WordPress would otherwise read the order before the change.
 */
class OrderNotifierDoliWPshop
{
	/**
	 * Triggers about an order (the object is the order).
	 */
	const ORDER_TRIGGERS = array('ORDER_CLASSIFY_BILLED', 'ORDER_CLOSE', 'ORDER_CANCEL', 'PAYMENTONLINE_PAYMENT_OK');

	/**
	 * Triggers about a shipment (the order is its origin).
	 */
	const SHIPPING_TRIGGERS = array('SHIPPING_VALIDATE', 'SHIPPING_CLOSED');

	/**
	 * Triggers about an invoice (the orders are linked to it).
	 */
	const INVOICE_TRIGGERS = array('BILL_PAYED');

	/**
	 * @var int[] Order IDs to notify, as keys.
	 */
	private static $orders = array();

	/**
	 * @var bool Whether the shutdown function is registered.
	 */
	private static $registered = false;

	/**
	 * Queues the orders changed by a trigger.
	 *
	 * @param  string       $action Trigger code.
	 * @param  CommonObject $object Object of the trigger.
	 * @return void
	 */
	public static function queue($action, $object)
	{
		global $conf;

		if (empty($conf->global->WPSHOP_URL_WORDPRESS) || empty($conf->global->WPSHOP_TOKEN) || !is_object($object)) {
			return;
		}

		$order_ids = array();

		if (in_array($action, self::ORDER_TRIGGERS) && isset($object->element) && $object->element == 'commande') {
			$order_ids[] = (int) $object->id;
		} elseif (in_array($action, self::SHIPPING_TRIGGERS)) {
			$origin = !empty($object->origin_type) ? $object->origin_type : (!empty($object->origin) ? $object->origin : '');
			if ($origin == 'commande' && !empty($object->origin_id)) {
				$order_ids[] = (int) $object->origin_id;
			}
		} elseif (in_array($action, self::INVOICE_TRIGGERS) && !empty($object->id) && method_exists($object, 'fetchObjectLinked')) {
			$object->fetchObjectLinked(null, 'commande', $object->id, $object->element);
			if (!empty($object->linkedObjectsIds['commande'])) {
				foreach ((array) $object->linkedObjectsIds['commande'] as $order_id) {
					$order_ids[] = (int) $order_id;
				}
			}
		}

		foreach ($order_ids as $order_id) {
			if ($order_id > 0) {
				self::$orders[$order_id] = true;
			}
		}

		if (!empty(self::$orders) && !self::$registered) {
			self::$registered = true;
			register_shutdown_function(array(__CLASS__, 'flush'));
		}
	}

	/**
	 * Calls WPshop for every queued order (end of the request, after the commit).
	 * Short timeouts: a WordPress down must not slow Dolibarr. WPshop checks the orders
	 * every hour anyway.
	 *
	 * @return void
	 */
	public static function flush()
	{
		global $conf;

		$order_ids = array_keys(self::$orders);
		self::$orders = array();

		if (empty($order_ids) || !function_exists('curl_init')) {
			return;
		}

		$url = rtrim($conf->global->WPSHOP_URL_WORDPRESS, '/') . '/wp-json/wpshop/v2/order/notify';

		foreach ($order_ids as $order_id) {
			$data = json_encode(array('order_id' => $order_id));

			$ch = curl_init();
			curl_setopt($ch, CURLOPT_URL, $url);
			curl_setopt($ch, CURLOPT_HTTPHEADER, array(
				'Content-Type: application/json',
				'WPAPIKEY: ' . $conf->global->WPSHOP_TOKEN,
				'Content-Length: ' . strlen($data),
			));
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
			curl_setopt($ch, CURLOPT_TIMEOUT, 30);

			$output = curl_exec($ch);
			$code   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
			$error  = curl_error($ch);
			curl_close($ch);

			if ($code >= 200 && $code < 300) {
				dol_syslog('DoliWPshop: WPshop notified of the order ' . $order_id . ': ' . $output, LOG_DEBUG);
			} else {
				dol_syslog('DoliWPshop: WPshop not notified of the order ' . $order_id . ' (HTTP ' . $code . ' ' . $error . '): ' . substr((string) $output, 0, 300), LOG_WARNING);
			}
		}
	}
}
