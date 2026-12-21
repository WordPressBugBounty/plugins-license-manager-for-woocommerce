<?php

namespace LicenseManagerForWooCommerce\Models\Resources;

use LicenseManagerForWooCommerce\Abstracts\ResourceModel as AbstractResourceModel;
use LicenseManagerForWooCommerce\Interfaces\Model as ModelInterface;
use stdClass;

defined( 'ABSPATH' ) || exit;

class ProductInstalledOn extends AbstractResourceModel implements ModelInterface {

	protected $id;


	protected $license_id;

	protected $host;

	protected $last_ping;


	public function __construct( $product_installed_on ) {
		if ( ! $product_installed_on instanceof stdClass ) {
			return;
		}

		$this->id         = null === $product_installed_on->id ? null : (int) $product_installed_on->id;
		$this->license_id = null === $product_installed_on->license_id ? null : (int) $product_installed_on->license_id;
		$this->host       = $product_installed_on->host;
		$this->last_ping  = $product_installed_on->last_ping;
	}

	
	public function getId() {
		return $this->id;
	}

	
	public function setId( $id ) {
		$this->id = $id;
	}

	
	public function getLicenseId() {
		return $this->license_id;
	}

	public function setLicenseId( $license_id ) {
		$this->license_id = $license_id;
	}


	public function getHost() {
		return $this->host;
	}

	
	public function setHost( $host ) {
		$this->host = $host;
	}


	public function getLastPing() {
		return $this->last_ping;
	}

	public function setLastPing( $last_ping ) {
		$this->last_ping = $last_ping;
	}

	/**
	 * Returns the class properties as an array.
	 *
	 * @return array
	 */
	public function toArray() {
		return array(
			'id'         => $this->id,
			'license_id' => $this->license_id,
			'host'       => $this->host,
			'last_ping'  => $this->last_ping,
		);
	}
}
