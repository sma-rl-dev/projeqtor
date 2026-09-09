<?php 
/*** COPYRIGHT NOTICE *********************************************************
 *
 * Copyright 2009-2017 ProjeQtOr - Pascal BERNARD - support@projeqtor.org
 * Contributors : -
 *
 * This file is part of ProjeQtOr.
 * 
 * ProjeQtOr is free software: you can redistribute it and/or modify it under 
 * the terms of the GNU Affero General Public License as published by the Free 
 * Software Foundation, either version 3 of the License, or (at your option) 
 * any later version.
 * 
 * ProjeQtOr is distributed in the hope that it will be useful, but WITHOUT ANY
 * WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS 
 * FOR A PARTICULAR PURPOSE.  See the GNU Affero General Public License for 
 * more details.
 *
 * You should have received a copy of the GNU Affero General Public License along with
 * ProjeQtOr. If not, see <http://www.gnu.org/licenses/>.
 *
 * You can get complete code of ProjeQtOr, other resource, help and information
 * about contributors at http://www.projeqtor.org 
 *     
 *** DO NOT REMOVE THIS NOTICE ************************************************/

/* ============================================================================
 * Client is the owner of a project.
 */  
require_once('_securityCheck.php'); 
class ClientMain extends SqlElement {

  // extends SqlElement, so has $id
  public $_sec_Description;
  public $id;    // redefine $id to specify its visiblez place 
  public $name;
  public $idClientType;
  public $clientCode;
  public $idPaymentDelay;
  public $taxPct;
  public $companyNumber;
  public $numTax;
  public $idle;
  public $description;
  public $_sec_Address;
  public $designation;
  public $street;
  public $complement;
  public $zip;
  public $city;
  public $state;
  public $country;
  public $_sec_Projects;
  public $_spe_projects;
  public $_sec_Contacts;
  public $_spe_contacts;
  public $_sec_AttributionVote;
  public $_spe_attributionVote;
  public $_spe_situation;
  public $_sec_QuotationsList;
  public $_spe_Quotation;
  public $_sec_CommandsList;
  public $_spe_Command;
  public $_sec_BillsList;
  public $_spe_Bill;
  public $_sec_TicketsClient;
  public $_spe_tickets;
  public $_sec_eventProspect;
  public $_spe_ProspectEvent;
  public $_sec_Link;
  public $_Link=array();
  public $_Attachment=array();
  public $_Note=array();
  public $_nbColMax=3;
  
  private static $_layout='
    <th field="id" formatter="numericFormatter" width="10%"># ${id}</th>
    <th field="name" width="30%">${clientName}</th>
  	<th field="nameClientType" width="15%">${idClientType}</th> 
    <th field="clientCode" width="15%">${clientCode}</th> 
    <th field="namePaymentDelay" width="15%">${paymentDelay}</th>
    <th field="taxPct" width="5%" formatter="percentSimpleFormatter">${tax}</th>
    <th field="idle" width="5%" formatter="booleanFormatter">${idle}</th>
    ';
  
  private static $_colCaptionTransposition = array('name'=> 'clientName', 'idPaymentDelay'=>'paymentDelay');
  private static $_fieldsAttributes=array(
      'name'=>'required',
      'idClientType'=>'required'
  );
  private static $_databaseColumnName = array('taxPct'=>'tax');
  
   /** ==========================================================================
   * Constructor
   * @param $id Int the id of the object in the database (null if not stored yet)
   * @return void
   */ 
  function __construct($id = NULL, $withoutDependentObjects=false) {
    parent::__construct($id,$withoutDependentObjects);
  }

  
   /** ==========================================================================
   * Destructor
   * @return void
   */ 
  function __destruct() {
    parent::__destruct();
  }

// ============================================================================**********
// GET STATIC DATA FUNCTIONS
// ============================================================================**********
  
  /** ==========================================================================
   * Return the specific layout
   * @return String the layout
   */
  protected function getStaticLayout() {
    return self::$_layout;
  }
  
  /** ==========================================================================
   * Return the specific fieldsAttributes
   * @return Array the fieldsAttributes  
   */
  protected function getStaticFieldsAttributes() {
    return self::$_fieldsAttributes;
  }
  
  /** ============================================================================
   * Return the specific colCaptionTransposition
   * @return String the colCaptionTransposition
   */
  protected function getStaticColCaptionTransposition($fld=null) {
    return self::$_colCaptionTransposition;
  }
  
  /** ========================================================================
   * Return the specific databaseTableName
   * @return String the databaseTableName
   */
  protected function getStaticDatabaseColumnName() {
    return self::$_databaseColumnName;
  }
  
  /** =========================================================================
   * Draw a specific item for the current class.
   * @param String $item the item. Correct values are : 
   *    - subprojects => presents sub-projects as a tree
   * @return String an html string able to display a specific item
   *  must be redefined in the inherited class
   */
  public function drawSpecificItem($item){
    global $print;
    $result="";
    if ($item=='projects') {
      $prj=new Project();
      $result .="<table><tr><td class='label' valign='top'><label>" . i18n('projects') . "&nbsp;:&nbsp;</label>";
      $result .="</td><td>";
      if ($this->id) {
        $result .= $prj->drawProjectsList(array('idClient'=>$this->id,'idle'=>'0'));
      }
      $result .="</td></tr></table>";
      return $result;
    } else if ($item=='contacts') {
      $con=new Contact();
      if ($this->id) {
        $result .= $con->drawContactsList(array('idClient'=>$this->id,'idle'=>'0'));
      }
      return $result;
    }else if ($item=='Quotation' or $item=="Command" or $item=="Bill"){
      $result .= drawClientElementList($item, $this);
      return $result;
    }else if($item=='attributionVote'){
      if($this->id){
        $votingAttr = new VotingAttribution();
        $critArray=array('idClient'=>$this->id);
        $list = $votingAttr->getSqlElementsFromCriteria($critArray);
        drawAttributionVote($this,$list);
        return $result;
      }
    } else if ($item=='ProspectEvent') {
      $canUpdate=securityGetAccessRightYesNo('menu'.get_class($this), 'update', $this)=="YES";
      if ($this->idle==1) {
        $canUpdate=false;
      }
      echo '<table style="width:100%;">';
      echo '<tr>';
      if (!$print) {
        echo '<td class="linkHeader" style="width:5%">';
        if ($this->id!=null and !$print and $canUpdate) {
          echo '<a onClick="addProspectEvent();" title="'.i18n('addProspectEvent').'" class="roundedButtonSmall">'.formatSmallButton('Add').'</a>';
        }
        echo '</td>';
      }
      echo '<td class="linkHeader" style="width:'.(($print)?'10':'5').'%">'.i18n('colId').'</td>';
      echo '<td class="linkHeader sortable" style="width:25%;cursor:pointer" onclick="onColumnHeaderClickedSort(event)">'.i18n('colType').'</td>';
      echo '<td class="linkHeader sortable" style="width:65%;cursor:pointer" onclick="onColumnHeaderClickedSort(event)">'.i18n('colName').'</td>';
      echo '</tr>';
      $pe=new ProspectEvent();
      $list = $pe->getSqlElementsFromCriteria(array('idProspect'=>($this->id??'0')),null,null,'eventDateTime DESC');
      foreach ($list as $event) {
        if (!$print) {
          echo '<td class="linkData" style="text-align:center;width:5%;white-space:nowrap;">';
          echo '  <a onClick="editProspectEvent('."'".htmlEncode($event->id)."'".');" title="'.i18n('editProspectEvent').'" > '.formatSmallButton('Edit').'</a>';
          echo '  <a onClick="removeProspectEvent('."'".htmlEncode($event->id)."'".');" title="'.i18n('removeProspectEvent').'" > '.formatSmallButton('Remove').'</a>';
          echo '</td>';
        }
        echo '<td class="linkData">#'.$event->id.'</td>';
        echo '<td class="linkData">'.SqlList::getNameFromId('ProspectEventType',$event->idProspectEventType).'</td>';
        echo '<td class="linkData">';
        echo '<table style="width:100%; border-collapse:collapse;"><tr>';
        echo '<td style="text-align:left; vertical-align:top;">';
        echo htmlEncode($event->name);
        echo '</td>';
        echo '<td style="text-align:right; vertical-align:center;">';
        
        echo '<span style="display:inline-block;position: relative; top:-6px;">';
        if ($event->description) {
          echo formatCommentThumb('<b>'.ucfirst(i18n('colDescription')).":</b>\n\n".$event->description, null,true);
        }
        echo '</span>';
        echo '<span style="display:inline-block;margin-left:2px;">';
        echo formatUserThumb($event->idUser, SqlList::getNameFromId('Affectable', $event->idUser), 'Creator');
        echo '</span>';
        echo '<span style="display:inline-block; margin-left:7px;">';
        echo formatDateThumb($event->eventDateTime, null);
        echo '</span>';
        
        echo '</td></tr></table></td>';
        echo '</tr>';
      }
      echo '</table>';
      $valueTotal = count($list);
      echo '<input id="ProspectEventCount" type="hidden" value="'.$valueTotal.'" />';
    }
  }
  public function setAttributes() {
    if (Parameter::getGlobalParameter('manageTicketCustomer') != 'YES') {
      self::$_fieldsAttributes["_sec_TicketsClient"]='hidden';
      self::$_fieldsAttributes["_spe_tickets"]='hidden';
    }
    $clientElementList = Parameter::getUserParameter('clientElementList');
    if($clientElementList == 'false' or !$this->id){
      self::$_fieldsAttributes['_sec_QuotationsList']='hidden';
      self::$_fieldsAttributes['_sec_CommandsList']='hidden';
      self::$_fieldsAttributes['_sec_BillsList']='hidden';
    }
    if(! Module::isModuleActive('moduleCrmProspect') ){ 
       self::$_fieldsAttributes['_sec_eventProspect']='hidden';
       self::$_fieldsAttributes['_spe_ProspectEvent']='hidden';
    }
  }
  
}
?>