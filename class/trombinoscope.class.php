<?php
/* Copyright (C) 2026		François Brichart			<francois@disqutons.fr>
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
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    trombinoscope/class/trombinoscope.class.php
 * \ingroup trombinoscope
 * \brief   Builds the list of the people displayed in the trombinoscope.
 *
 * The module does not create any table: it reads the users (llx_user) and/or the members
 * (llx_adherent) of Dolibarr, with their extrafields.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
require_once __DIR__.'/../lib/trombinoscope.lib.php';

/**
 * Class reading the people of the trombinoscope
 */
class TrombinoscopeManager
{
	/** @var DoliDB */
	public $db;

	/** @var string Error message */
	public $error = '';

	/** @var ExtraFields Extrafields of the members and users */
	public $extrafields;

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
		$this->extrafields = new ExtraFields($db);
		if (isModEnabled('adherent')) {
			$this->extrafields->fetch_name_optionals_label('adherent');
		}
		$this->extrafields->fetch_name_optionals_label('user');
	}

	/**
	 * Main source of the people: 'member' or 'user'.
	 * The member source is only available when the Members module is enabled.
	 *
	 * @return string
	 */
	public static function getSource()
	{
		if (getDolGlobalString('TROMBINOSCOPE_SOURCE', 'user') == 'member' && isModEnabled('adherent')) {
			return 'member';
		}
		return 'user';
	}

	/**
	 * SQL expression returning the value of the source record or, failing that, of the other record.
	 *
	 * @param	string	$memberexpr	Column of the member (alias a)
	 * @param	string	$userexpr	Column of the user (alias u)
	 * @return	string
	 */
	protected function coalesce($memberexpr, $userexpr)
	{
		if (!isModEnabled('adherent')) {
			// No join on the members: only the user record exists
			return $userexpr;
		}
		if (self::getSource() == 'member') {
			return 'COALESCE('.$memberexpr.', '.$userexpr.')';
		}
		return 'COALESCE('.$userexpr.', '.$memberexpr.')';
	}

	/**
	 * Standard fields that can be displayed below the name of the person.
	 *
	 * @return array<string,array{label:string,sql:string,type:string}>
	 */
	public function getStandardFields()
	{
		$fields = array(
			'email' => array('label' => 'Email', 'sql' => $this->coalesce('a.email', 'u.email'), 'type' => 'email'),
			'phone_mobile' => array('label' => 'PhoneMobile', 'sql' => $this->coalesce('a.phone_mobile', 'u.user_mobile'), 'type' => 'phone'),
			'phone_pro' => array('label' => 'PhonePro', 'sql' => $this->coalesce('a.phone', 'u.office_phone'), 'type' => 'phone'),
			'town' => array('label' => 'Town', 'sql' => $this->coalesce('a.town', 'u.town'), 'type' => 'text'),
			'job' => array('label' => 'PostOrFunction', 'sql' => 'u.job', 'type' => 'text'),
		);
		if (isModEnabled('adherent')) {
			$fields['membertype'] = array('label' => 'MemberType', 'sql' => 't.libelle', 'type' => 'text');
		}
		return $fields;
	}

	/**
	 * Extrafields that can be displayed, prefixed with ef_member_ or ef_user_.
	 *
	 * @return array<string,array{label:string,elementtype:string,name:string}>
	 */
	public function getExtraFields()
	{
		global $langs;

		$fields = array();
		$prefixes = array('adherent' => 'ef_member_', 'user' => 'ef_user_');
		$titles = array('adherent' => $langs->trans('Member'), 'user' => $langs->trans('User'));
		foreach ($prefixes as $elementtype => $prefix) {
			if (empty($this->extrafields->attributes[$elementtype]['label']) || !is_array($this->extrafields->attributes[$elementtype]['label'])) {
				continue;
			}
			foreach ($this->extrafields->attributes[$elementtype]['label'] as $name => $label) {
				$type = $this->extrafields->attributes[$elementtype]['type'][$name];
				if ($type == 'separate' || !preg_match('/^[a-z0-9_]+$/i', $name)) {
					continue;
				}
				$fields[$prefix.$name] = array(
					'label' => $titles[$elementtype].' - '.$langs->trans($label),
					'elementtype' => $elementtype,
					'name' => $name,
				);
			}
		}
		return $fields;
	}

	/**
	 * List of all the fields offered in the setup (key => translated label).
	 *
	 * @return array<string,string>
	 */
	public function getFieldsForSetup()
	{
		global $langs;

		$list = array();
		foreach ($this->getStandardFields() as $key => $def) {
			$list[$key] = $langs->trans($def['label']);
		}
		foreach ($this->getExtraFields() as $key => $def) {
			$list[$key] = $def['label'];
		}
		return $list;
	}

	/**
	 * Fields chosen in the setup, in the order of the list of available fields.
	 *
	 * @return array<string>
	 */
	public function getSelectedFields()
	{
		$selected = array_filter(explode(',', getDolGlobalString('TROMBINOSCOPE_FIELDS', 'email,phone_mobile')));
		$available = array_keys($this->getStandardFields() + $this->getExtraFields());
		return array_values(array_intersect($available, $selected));
	}

	/**
	 * List of the integer ids stored in a constant such as "1,4,7".
	 *
	 * @param	string	$constname	Name of the constant
	 * @return	array<int>
	 */
	protected static function getIdsFromConst($constname)
	{
		$ids = array();
		foreach (explode(',', getDolGlobalString($constname)) as $id) {
			if ((int) $id > 0) {
				$ids[] = (int) $id;
			}
		}
		return $ids;
	}

	/**
	 * Return the people to display.
	 *
	 * @param	int		$limit		Maximum number of people (0 = all)
	 * @param	int		$onlynew	1 = only the newcomers, from the most recent to the oldest
	 * @return	array<int,stdClass>|int	Array of objects (see the end of the method), or -1 on error
	 */
	public function fetchPeople($limit = 0, $onlynew = 0)
	{
		global $user;

		$source = self::getSource();
		$standardfields = $this->getStandardFields();
		$extrafieldsdef = $this->getExtraFields();
		$selectedfields = $this->getSelectedFields();
		$durationnew = getDolGlobalInt('TROMBINOSCOPE_NEW_DURATION', 6);
		$memberenabled = isModEnabled('adherent');

		$sql = "SELECT u.rowid as uid, u.photo as uphoto, u.login as ulogin, u.email as uemail, u.statut as ustatus, u.admin as uadmin, u.entity as uentity,";
		$sql .= " ".$this->coalesce('a.firstname', 'u.firstname')." as firstname,";
		$sql .= " ".$this->coalesce('a.lastname', 'u.lastname')." as lastname,";
		$sql .= " ".$this->coalesce('a.gender', 'u.gender')." as gender,";
		$sql .= " ".$this->coalesce('a.datec', 'u.datec')." as datesince";
		if ($memberenabled) {
			$sql .= ", a.rowid as aid, a.ref as aref, a.photo as aphoto, a.login as alogin, a.email as aemail, a.statut as astatus, a.morphy as amorphy, a.entity as aentity";
		}
		foreach ($selectedfields as $key) {
			if (isset($standardfields[$key])) {
				$sql .= ", ".$standardfields[$key]['sql']." as f_".$key;
			} else {
				$alias = ($extrafieldsdef[$key]['elementtype'] == 'adherent') ? 'ae' : 'ue';
				$sql .= ", ".$alias.".".$extrafieldsdef[$key]['name']." as f_".$key;
			}
		}

		if ($source == 'member') {
			$sql .= " FROM ".$this->db->prefix()."adherent as a";
			$sql .= " LEFT JOIN ".$this->db->prefix()."user as u ON u.fk_member = a.rowid";
		} else {
			$sql .= " FROM ".$this->db->prefix()."user as u";
			if ($memberenabled) {
				$sql .= " LEFT JOIN ".$this->db->prefix()."adherent as a ON a.rowid = u.fk_member";
			}
		}
		if ($memberenabled) {
			$sql .= " LEFT JOIN ".$this->db->prefix()."adherent_type as t ON t.rowid = a.fk_adherent_type";
			$sql .= " LEFT JOIN ".$this->db->prefix()."adherent_extrafields as ae ON ae.fk_object = a.rowid";
		}
		$sql .= " LEFT JOIN ".$this->db->prefix()."user_extrafields as ue ON ue.fk_object = u.rowid";

		if ($source == 'member') {
			// Validated members, natural persons only
			$sql .= " WHERE a.entity IN (".getEntity('adherent').")";
			$sql .= " AND a.statut = 1 AND a.morphy = 'phy'";
			$typeids = self::getIdsFromConst('TROMBINOSCOPE_MEMBER_TYPES');
			if (count($typeids)) {
				$sql .= " AND a.fk_adherent_type IN (".$this->db->sanitize(implode(',', $typeids)).")";
			}
		} else {
			// Active internal users
			$sql .= " WHERE u.entity IN (".getEntity('user').")";
			$sql .= " AND u.statut = 1 AND u.fk_soc IS NULL";
			if ($memberenabled && getDolGlobalInt('TROMBINOSCOPE_USERS_ONLY_MEMBERS')) {
				$sql .= " AND a.rowid IS NOT NULL AND a.statut = 1";
			}
			$groupids = self::getIdsFromConst('TROMBINOSCOPE_USER_GROUPS');
			if (count($groupids)) {
				$sql .= " AND u.rowid IN (SELECT ugu.fk_user FROM ".$this->db->prefix()."usergroup_user as ugu";
				$sql .= " WHERE ugu.fk_usergroup IN (".$this->db->sanitize(implode(',', $groupids))."))";
			}
		}

		$datelimitnew = ($durationnew > 0) ? dol_time_plus_duree(dol_now(), -$durationnew, 'm') : 0;
		if ($onlynew) {
			if (empty($datelimitnew)) {
				return array();
			}
			$sql .= " AND ".$this->coalesce('a.datec', 'u.datec')." >= '".$this->db->idate($datelimitnew)."'";
			$sql .= $this->db->order('datesince', 'DESC');
		} elseif (getDolGlobalString('TROMBINOSCOPE_SORT', 'firstname') == 'lastname') {
			$sql .= $this->db->order('lastname,firstname', 'ASC,ASC');
		} else {
			$sql .= $this->db->order('firstname,lastname', 'ASC,ASC');
		}
		if ($limit > 0) {
			$sql .= $this->db->plimit($limit, 0);
		}

		dol_syslog(__METHOD__, LOG_DEBUG);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		$canreadmember = $memberenabled && $user->hasRight('adherent', 'lire');
		$canreaduser = $user->hasRight('user', 'user', 'lire');

		$people = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$person = new stdClass();
			$person->firstname = (string) $obj->firstname;
			$person->lastname = (string) $obj->lastname;
			$person->fullname = dolGetFirstLastname($person->firstname, $person->lastname);
			$datesince = $this->db->jdate($obj->datesince);
			$person->isnew = ($datelimitnew && $datesince && $datesince >= $datelimitnew) ? 1 : 0;
			$person->datesince = $datesince;
			$person->photourl = trombinoscopeGetPhotoUrl($obj, $source == 'member', (string) $obj->gender);

			// Link to the card, only if the user is allowed to read it
			$person->link = '';
			$aid = $memberenabled ? (int) $obj->aid : 0;
			if ($source == 'member' && $aid && $canreadmember) {
				$person->link = $this->getMemberLink($obj);
			} elseif ($obj->uid && ($canreaduser || (int) $obj->uid == (int) $user->id)) {
				$person->link = $this->getUserLink($obj);
			} elseif ($aid && $canreadmember) {
				$person->link = $this->getMemberLink($obj);
			}

			// Values of the chosen fields, already formatted as HTML
			$person->fields = array();
			foreach ($selectedfields as $key) {
				$value = $obj->{'f_'.$key};
				if ($value === null || $value === '') {
					continue;
				}
				if (isset($standardfields[$key])) {
					$html = $this->formatStandardValue($standardfields[$key]['type'], (string) $value);
					$label = $standardfields[$key]['label'];
				} else {
					$def = $extrafieldsdef[$key];
					$html = $this->extrafields->showOutputField($def['name'], $value, '', $def['elementtype']);
					$label = $def['label'];
				}
				if ($html !== '') {
					$person->fields[$key] = array('label' => $label, 'html' => $html);
				}
			}

			$people[] = $person;
		}
		$this->db->free($resql);

		return $people;
	}

	/**
	 * Standard Dolibarr link to a user. The object is filled in from the row already read, to avoid
	 * one more query per person.
	 *
	 * @param	stdClass	$obj	SQL row read by fetchPeople()
	 * @return	string				HTML
	 */
	protected function getUserLink($obj)
	{
		$userstatic = new User($this->db);
		$userstatic->id = (int) $obj->uid;
		$userstatic->ref = (string) $obj->uid;
		$userstatic->login = $obj->ulogin;
		$userstatic->firstname = dol_string_nohtmltag((string) $obj->firstname);
		$userstatic->lastname = dol_string_nohtmltag((string) $obj->lastname);
		$userstatic->gender = $obj->gender;
		$userstatic->email = $obj->uemail;
		$userstatic->photo = $obj->uphoto;
		$userstatic->admin = (int) $obj->uadmin;
		$userstatic->entity = (int) $obj->uentity;
		$userstatic->status = (int) $obj->ustatus;
		$userstatic->statut = (int) $obj->ustatus; // Read instead of status by the oldest versions

		return $userstatic->getNomUrl(0, '', 0, 0, 0);
	}

	/**
	 * Standard Dolibarr link to a member, see getUserLink().
	 *
	 * @param	stdClass	$obj	SQL row read by fetchPeople()
	 * @return	string				HTML
	 */
	protected function getMemberLink($obj)
	{
		require_once DOL_DOCUMENT_ROOT.'/adherents/class/adherent.class.php';

		$memberstatic = new Adherent($this->db);
		$memberstatic->id = (int) $obj->aid;
		$memberstatic->ref = $obj->aref;
		$memberstatic->login = $obj->alogin;
		$memberstatic->firstname = dol_string_nohtmltag((string) $obj->firstname);
		$memberstatic->lastname = dol_string_nohtmltag((string) $obj->lastname);
		$memberstatic->gender = $obj->gender;
		$memberstatic->email = $obj->aemail;
		$memberstatic->photo = $obj->aphoto;
		$memberstatic->morphy = $obj->amorphy;
		$memberstatic->entity = (int) $obj->aentity;
		$memberstatic->status = (int) $obj->astatus;
		$memberstatic->statut = (int) $obj->astatus; // Read instead of status by the oldest versions

		return $memberstatic->getNomUrl(0);
	}

	/**
	 * HTML rendering of the value of a standard field.
	 *
	 * @param	string	$type	email, phone or text
	 * @param	string	$value	Raw value
	 * @return	string
	 */
	protected function formatStandardValue($type, $value)
	{
		if ($type == 'email' && isValidEmail($value)) {
			return '<a href="mailto:'.dol_escape_htmltag($value).'">'.dol_escape_htmltag($value).'</a>';
		}
		if ($type == 'phone') {
			return '<a href="tel:'.dol_escape_htmltag(preg_replace('/[^0-9+]/', '', $value)).'">'.dol_escape_htmltag($value).'</a>';
		}
		return dol_escape_htmltag($value);
	}
}
