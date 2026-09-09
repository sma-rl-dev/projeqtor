<?PHP
/**
 * * COPYRIGHT NOTICE *********************************************************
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
 * FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License for
 * more details.
 *
 * You should have received a copy of the GNU Affero General Public License along with
 * ProjeQtOr. If not, see <http://www.gnu.org/licenses/>.
 *
 * You can get complete code of ProjeQtOr, other resource, help and information
 * about contributors at http://www.projeqtor.org
 *
 * ** DO NOT REMOVE THIS NOTICE ***********************************************
 */

/**
 * ===========================================================================
 * generic functions for json extractions
 */
require_once "../tool/projeqtor.php";
//session_write_close(); // Do not activate : generates issue on saving ProductVersion
function jsonGetFilterArray($filterObjectClass, $comboDetail=false, $idReportLayout=null) {
  $arrayFilter=array();
  if(!$idReportLayout){
    if (!$comboDetail and is_array(getSessionUser()->_arrayFilters)) {
      if (array_key_exists($filterObjectClass, getSessionUser()->_arrayFilters)) {
        $arrayFilter=getSessionUser()->_arrayFilters[$filterObjectClass];
      }
    } else if ($comboDetail and is_array(getSessionUser()->_arrayFiltersDetail)) {
      if (array_key_exists($filterObjectClass, getSessionUser()->_arrayFiltersDetail)) {
        $arrayFilter=getSessionUser()->_arrayFiltersDetail[$filterObjectClass];
      }
    }
    foreach ($arrayFilter as $idx=>$arr) {
      if (isset($arr['sql']['attribute']) && pq_strpos($arr['sql']['attribute'], 'PlanningMode')>0) {
        $arrayFilter[$idx]['sql']['attribute']=pq_str_replace(array(
            'idActivityPlanningMode', 
            'idTestSessionPlanningMode', 
            'idMilestonePlanningMode'), 'idPlanningMode', $arr['sql']['attribute']);
      }
    }
  }else{
    $reportLayout = new ReportLayout($idReportLayout);
    if($reportLayout->idFilter){
      $idFilterCriteriaList = SqlList::getListWithCrit('FilterCriteria', array('idFilter'=>$reportLayout->idFilter), 'id');
    }else{
      $idFilterCriteriaList = SqlList::getListWithCrit('FilterCriteria', array('idFilter'=>$reportLayout->id, 'isReportList'=>'1'), 'id');
    }
    foreach ($idFilterCriteriaList as $idFilterCriteria){
      $arrayDisp=array();
      $arraySql=array();
      $filterCriteria = new FilterCriteria($idFilterCriteria);
      $arrayDisp["attribute"]=$filterCriteria->dispAttribute;
      $arrayDisp["operator"]=$filterCriteria->dispOperator;
      $arrayDisp["value"]=$filterCriteria->dispValue;
      $arraySql["attribute"]=$filterCriteria->sqlAttribute;
      $arraySql["operator"]=$filterCriteria->sqlOperator;
      $arraySql["value"]=$filterCriteria->sqlValue;
      $orOperator=$filterCriteria->orOperator;
      $arrayFilter[]=array("disp"=>$arrayDisp,"sql"=>$arraySql,"orOperator"=>$orOperator);
    }
  }
  return $arrayFilter;
}

function jsonBuildSortCriteria(&$querySelect, &$queryFrom, &$queryWhere, &$queryOrderBy, &$idTab, $arrayFilter, $obj) {
  $objectClass=($obj)?get_class($obj):'';
  $table=$obj->getDatabaseTableName();
  $orderClauses = [];
  $groupStack = [];
  foreach ($arrayFilter as $crit) {
    if ($crit['sql']['attribute'] == 'itemName' && $crit['sql']['operator']=='SORT') {
      $queryOrderBy .= ($queryOrderBy == '') ? '' : ', ';
      $queryOrderBy .= " CASE ";
      $ass = new Assignment();
      $assTable = $ass->getDatabaseTableName();
      $queryRefTypes = Sql::query("SELECT DISTINCT refType FROM $assTable");
      $refTypes = [];
      $isPgSql = Sql::isPgsql();
      foreach ($queryRefTypes as $row) {
        if ($isPgSql){
          if (isset($row['reftype']) && !in_array($row['reftype'], $refTypes)) {
            if (class_exists($row['reftype'])) $refTypes[] = $row['reftype'];
          }
        }else{
          if (isset($row['refType']) && !in_array($row['refType'], $refTypes)) {
            if (class_exists($row['refType'])) $refTypes[] = $row['refType'];
          }
        }
      }
      foreach ($refTypes as $refType) {
        $alias = strtoupper(substr($refType, 0, 2));
        $queryOrderBy .= " WHEN $table.refType = '$refType' THEN $alias.name ";
      }
      $queryOrderBy .= " ELSE NULL END " . $crit['sql']['value'];
      continue;
    }
    
    if ($crit['sql']['operator']=='SORT') {
      $doneSort=false;
      $split=pq_explode('_', $crit['sql']['attribute']);
      if (pq_strpos($crit['sql']['attribute'], '__id')>0) $split=array();
      
      if (isset($crit['isGroup']) && $crit['isGroup'] == 1) { // (
        $orderClauses[] = "(";
        array_push($groupStack, true);
      }
      
      if (count($split)>1) {
        $externalClass=$split[0];
        $externalObj=new $externalClass();
        $externalTable=$externalObj->getDatabaseTableName();
        $idTab+=1;
        $externalTableAlias='T'.$idTab;
        $queryFrom.=' left join '.$externalTable.' as '.$externalTableAlias.' on ( '.$externalTableAlias.".refType='".get_class($obj)."' and ".$externalTableAlias.'.refId = '.$table.'.id )';
        $queryOrderBy.=($queryOrderBy=='')?'':', ';
        $queryOrderBy.=" ".$externalTableAlias.'.'.(($split[1]=='wbs' and property_exists($externalObj, 'wbsSortable'))?'wbsSortable':$split[1])." ".$crit['sql']['value'];
        $doneSort=true;
      }
      if (pq_substr($crit['sql']['attribute'], 0, 2)=='id' and pq_strlen($crit['sql']['attribute'])>2) {
        $externalClass=pq_substr($crit['sql']['attribute'], 2);
        if ($externalClass=='MacroStatus') $externalClass='MacroTicketStatus';
        $externalObj=new $externalClass();
        $externalTable=$externalObj->getDatabaseTableName();
        $sortColumn='id';
        if (property_exists($externalObj, 'sortOrder') and $externalClass!='Project') {
          $sortColumn=$externalObj->getDatabaseColumnName('sortOrder');
        } else {
          $sortColumn=$externalObj->getDatabaseColumnName('name');
        }
        $idTab+=1;
        $externalTableAlias='T'.$idTab;
        $queryOrderBy.=($queryOrderBy=='')?'':', ';
        $queryOrderBy.=" ".$externalTableAlias.'.'.$sortColumn." ".pq_str_replace("'", "", $crit['sql']['value']);
        $queryFrom.=' left join '.$externalTable.' as '.$externalTableAlias.' on '.$table.".".$obj->getDatabaseColumnName('id'.$externalClass).' = '.$externalTableAlias.'.'.$externalObj->getDatabaseColumnName('id');
        $doneSort=true;
      }
      if (!$doneSort) {
        $queryOrderBy.=($queryOrderBy=='')?'':', ';
        $queryOrderBy.=" ".$table.".".$obj->getDatabaseColumnName($crit['sql']['attribute'])." ".$crit['sql']['value'];
      }
      
      if (isset($crit['isGroup']) && $crit['isGroup'] == 2) { // )
        if (!empty($groupStack)) {
          array_pop($groupStack);
          $orderClauses[] = ")";
        }
      }
      
    }
  }
}

function jsonBuildWhereCriteria(&$querySelect, &$queryFrom, &$queryWhere, &$queryOrderBy, &$idTab, $arrayFilter, $obj) {
  $objectClass=($obj)?get_class($obj):'';
  $table=$obj->getDatabaseTableName();
  $queryWhereTmp='';
  $filterIsDynamic=false;
  $isPgSql = Sql::isPgsql();
  foreach ($arrayFilter as $crit) {
    if (array_key_exists('isDynamic', $crit) and $crit['isDynamic']=='1') {
      $filterIsDynamic=true;
      break;
    }
  }
  if (!$filterIsDynamic and count($arrayFilter)>0) {
    $arrayFilter=array_values($arrayFilter);
    for ($i=0; $i<count($arrayFilter); $i++) {
      $crit=$arrayFilter[$i];
      if ( isset($crit['sql']['operator']) and ($crit['sql']['operator']=='IN' || $crit['sql']['operator']=='NOT IN') and $crit['sql']['value']=='0') continue; // Dynamic filter not set
      if (isset($crit['sql']['operator']) and $crit['sql']['operator']!='SORT') { // Sorting already applied previously
        $split=pq_explode('_', $crit['sql']['attribute']);
        if (pq_strpos($crit['sql']['attribute'], '__id')>0) $split=array();
        $critSqlValue=$crit['sql']['value'];
        if (pq_substr($crit['sql']['attribute'], -4, 4)=='Work' and pq_substr($critSqlValue,0,1)!='[' ) {
          if ($objectClass=='Ticket') {
            $critSqlValue=Work::convertImputation(pq_trim($critSqlValue, "'"));
          } else {
            $critSqlValue=Work::convertWork(pq_trim($critSqlValue, "'"));
          }
        }
        if ($crit['sql']['operator']=='IN' and ($crit['sql']['attribute']=='idProduct' or $crit['sql']['attribute']=='idProductOrComponent' or $crit['sql']['attribute']=='idComponent')) {
          $critSqlValue=pq_str_replace(array(' ', '(', ')'), '', $critSqlValue);
          $splitVal=pq_explode(',', $critSqlValue);
          $critSqlValue='(0';
          foreach ($splitVal as $idP) {
            $prod=new Product($idP);
            $critSqlValue.=', '.$idP;
            $list=$prod->getRecursiveSubProductsFlatList(false, false); // Will work only if selected is Product, not for Component
            foreach ($list as $idPrd=>$namePrd) {
              $critSqlValue.=', '.$idPrd;
            }
          }
          $critSqlValue.=')';
        }
        if ( $crit['sql']['attribute']=='idProject' and ($crit['sql']['operator']=='IN' or $crit['sql']['operator']=='NOT IN') ) { // Extend filter on Project to subprojects
          $lstProj=explode(',',pq_trim($critSqlValue,'()'));
          $res=array();
          foreach ($lstProj as $idP) {
            $idP=pq_trim($idP);
            $prj=new Project($idP,true);
            $list=$prj->getRecursiveSubProjectsFlatList(false,true);
            $res=array_merge_preserve_keys($res,$list);
          }
          $critSqlValue=transformListIntoInClause($res);
        }
        if ($crit['sql']['operator']=='IN' and ($critSqlValue==='0' or $critSqlValue==='' or $critSqlValue==')' or $critSqlValue===' ' or $critSqlValue===null)) {
          $critSqlValue='(0)';
        }
        
        if ($crit['sql']['attribute'] == 'itemName') {
          appendLogicalOperator($queryWhereTmp, $arrayFilter, $i, $crit);
          $queryWhereTmp .= '(';
          $ass = new Assignment();
          $assTable = $ass->getDatabaseTableName();
          $queryRefTypes = Sql::query("SELECT DISTINCT refType FROM $assTable");
          $refTypes = [];
          $isPgSql = Sql::isPgsql();
          foreach ($queryRefTypes as $row) {
            if ($isPgSql){
              if (isset($row['reftype']) && !in_array($row['reftype'], $refTypes)) {
                if (class_exists($row['reftype'])) $refTypes[] = $row['reftype'];
              }
            }else{
              if (isset($row['refType']) && !in_array($row['refType'], $refTypes)) {
                if (class_exists($row['refType'])) $refTypes[] = $row['refType'];
              }
            }
          }
          $conditions = [];
          $operator = strtoupper(trim($crit['sql']['operator']));
          foreach ($refTypes as $refType) {
            $alias = strtoupper(substr($refType, 0, 2));
            $conditions[] = "($table.refType = '$refType' AND $alias.name $operator " .$critSqlValue. ")"; 
          }
          if ($operator == 'IS NULL') {
            $refTypeList = "'" . implode("','", $refTypes) . "'";
            $conditions[] = "($table.refType NOT IN ($refTypeList))";
          }
          $queryWhereTmp .= implode(' OR ', $conditions) . ')';
          if (isset($crit['orOperator']) and $crit['orOperator']=='1') {
            $queryWhereTmp.=')';
          }
          continue;
        }
        if ($crit['sql']['attribute'] == 'indicatorFileNoteLink') {
          appendLogicalOperator($queryWhereTmp, $arrayFilter, $i, $crit);
          $aff=new Affectable(getSessionUser()->id,true);
          $idTeamCurrentUser = $aff->idTeam;
          $userId = getSessionUser()->id;
          $note = new Note();
          $noteTable = $note->getDatabaseTableName();
          $link = new Link();
          $linkTable = $link->getDatabaseTableName();
          $attachment = new Attachment();          
          $attachmentTable = $attachment->getDatabaseTableName();
          $operator = strtoupper(trim($crit['sql']['operator']));
          $nullOrNot = ($operator == 'IS NULL') ? '=' : '>';
          $andOr = ($operator == 'IS NULL') ? 'AND' : 'OR';
          $isNullIsNotNull = ($operator == 'IS NULL' || $operator == 'IS NOT NULL') ? true : false;
          $queryWhereTmp.='(';
          if ($operator == 'HASNOTES' || $isNullIsNotNull){
            $queryWhereTmp .= '((SELECT COUNT(n.id) FROM '.$noteTable.' n WHERE n.refType = \'' . $objectClass . '\' AND n.refId = ' . $table . '.id 
	                                      AND (n.idPrivacy=1 OR (n.idPrivacy=2 and n.idTeam=' . Sql::fmtId($idTeamCurrentUser) . ') OR (n.idPrivacy=3 and n.idUser=' . Sql::fmtId($userId) . '))) ' . $nullOrNot . ' 0) ';
            if ($isNullIsNotNull) $queryWhereTmp .= $andOr;
          }
          if ($operator == 'HASATTACHMENTS' || $isNullIsNotNull){
            $queryWhereTmp .= '((SELECT COUNT(a.id) FROM '.$attachmentTable.' a WHERE a.refType = \'' . $objectClass . '\' AND a.refId = ' . $table . '.id
                                        AND (a.idPrivacy=1 OR (a.idPrivacy=2 and a.idTeam=' . Sql::fmtId($idTeamCurrentUser) . ') OR (a.idPrivacy=3 and a.idUser=' . Sql::fmtId($userId) . '))) ' . $nullOrNot . ' 0) ';
            if ($isNullIsNotNull) $queryWhereTmp .=  $andOr;
          }
          if ($operator == 'HASLINKS' || $isNullIsNotNull){
            $queryWhereTmp .= '((SELECT COUNT(l.id) FROM '.$linkTable.' l WHERE (l.ref1Type = \'' . $objectClass . '\' AND l.ref1Id = ' . $table . '.id 
                                        OR l.ref2Type = \'' . $objectClass . '\' AND l.ref2Id = ' . $table . '.id)) ' . $nullOrNot .' 0) ';
          }
          if (isset($crit['orOperator']) and $crit['orOperator']=='1') {
            $queryWhereTmp.=')';
          }
          $queryWhereTmp.=')';
          continue;
        }
        if (count($split)>1) {
          $externalClass=$split[0];
          $externalObj=new $externalClass();
          $externalTable=$externalObj->getDatabaseTableName();
          $idTab+=1;
          $externalTableAlias='T'.$idTab;
          $queryFrom.=' left join '.$externalTable.' as '.$externalTableAlias.' on ( '.$externalTableAlias.".refType='".get_class($obj)."' and ".$externalTableAlias.'.refId = '.$table.'.id )';
          // FIX #3069 PBE - Start
          // $queryWhereTmp.=($queryWhereTmp=='' or $queryWhereTmp=='(')?'':' and ';
          if (isset($crit['orOperator']) and $crit['orOperator']=="1" and $i!=0) {
            $queryWhereTmp.=' or ';
          } else if (count($arrayFilter)>1 and $i+1<count($arrayFilter) and isset($arrayFilter[$i+1]['orOperator']) and $arrayFilter[$i+1]['orOperator']=='1') {
            $queryWhereTmp.=' and ';
            for ($j=$i+1; $j<count($arrayFilter) and $arrayFilter[$j]['orOperator']=='1'; $j++) {
              $queryWhereTmp.='(';
            }
          } else {
            $queryWhereTmp.=' and ';
          }
          $extField=$externalObj->getDatabaseColumnName($split[1]);
          $testField=pq_str_replace(array($externalClass.'_','[',']'),'',$critSqlValue);
          if ($critSqlValue=='['.$externalClass.'_'.$testField.']') { 
            $queryWhereTmp.=$externalTableAlias.".".$extField.' '.$crit['sql']['operator']." $externalTableAlias.$testField";
          }else if ($critSqlValue=='['.$testField.']') {
            $queryWhereTmp.=$externalTableAlias.".".$extField.' '.$crit['sql']['operator']." $table.$testField";
          }else if ($crit['sql']['operator']=='=month+' or $crit['sql']['operator']=='=year+'){
            $queryWhereTmp.=$externalTableAlias.".".$extField.' '.$critSqlValue;
          }else if ($testField and preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*([+\-x])\s*(\d+(?:\.\d+)?)$/', $testField, $matches)){
            $fieldName = $matches[1];
            $operatorCompare = $matches[2];
            if ($operatorCompare =="x") $operatorCompare='*';
            $filterCompareValue = $matches[3];
            if (substr($crit['sql']['attribute'], -4) === "Date" || substr($crit['sql']['attribute'], -8) === "DateTime") {
              if ($isPgSql) $queryWhereTmp .= $externalTableAlias . "." . $extField. " " . $crit['sql']['operator'] . " ". $externalTableAlias . "." . $fieldName . " ". $operatorCompare . " INTERVAL '" . $filterCompareValue . " day'";
              else $queryWhereTmp .= $externalTableAlias . "." . $extField. " " . $crit['sql']['operator'] . " ". $externalTableAlias . "." . $fieldName . " ". $operatorCompare . " INTERVAL " . $filterCompareValue . " DAY";
            } else if (substr($crit['sql']['attribute'], -4) === "Cost" || substr($crit['sql']['attribute'], -7) === "revenue" || substr($crit['sql']['attribute'], -6) === "Amount" || substr($crit['sql']['attribute'], -4) === "Work") {
              $queryWhereTmp .= $externalTableAlias . "." . $extField. " " . $crit['sql']['operator'] . " ". $externalTableAlias . "." . $fieldName . " ". $operatorCompare . " " . $filterCompareValue;
            }else{
              $queryWhereTmp .= $externalTableAlias . "." . $extField. " " . $crit['sql']['operator'] . " ". $externalTableAlias . "." . $fieldName . " ". $operatorCompare . " " . $filterCompareValue;
            }
          }else{
            $queryWhereTmp.=$externalTableAlias.".".$extField.' '.$crit['sql']['operator'].' '.$critSqlValue;
          }
        } else {
          if (! $crit['sql']['attribute'] and pq_trim($crit['sql']['operator'])!='exists' and pq_trim($crit['sql']['operator'])!='not exists') continue;
          if (isset($crit['orOperator']) and $crit['orOperator']=="1"  and $i!=0) {
            $queryWhereTmp.=' or ';
          } else if (count($arrayFilter)>1 and $i+1<count($arrayFilter) and isset($arrayFilter[$i+1]['orOperator']) and $arrayFilter[$i+1]['orOperator']=='1') {
            $queryWhereTmp.=' and ';
            for ($j=$i+1; $j<count($arrayFilter) and $arrayFilter[$j]['orOperator']=='1'; $j++) {
              $queryWhereTmp.='(';
            }
          } else {
            $queryWhereTmp.=' and ';
          }
          
          if (pq_trim($crit['sql']['operator'])!='exists' and pq_trim($crit['sql']['operator'])!='not exists') {
            $queryWhereTmp.="(".$table.".".$crit['sql']['attribute'].' ';
          }
          $testField=pq_str_replace(array('[',']'),'',$critSqlValue);
          if ($crit['sql']['operator']=='=month+' or $crit['sql']['operator']=='=year+') {
            $queryWhereTmp.=$critSqlValue;
          }else if ($critSqlValue=="[$testField]"){
            $queryWhereTmp.=$crit['sql']['operator']." $table.$testField";
          } else if ($testField and preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*([+\-x])\s*(\d+(?:\.\d+)?)$/', $testField, $matches)){
              $fieldName = $matches[1];
              $operatorCompare = $matches[2];
              if ($operatorCompare =="x") $operatorCompare='*';
              $filterCompareValue = $matches[3];
              if (substr($crit['sql']['attribute'], -4) === "Date" || substr($crit['sql']['attribute'], -8) === "DateTime") {
                if ($isPgSql) $queryWhereTmp .= " ".$crit['sql']['operator']." $fieldName $operatorCompare INTERVAL '$filterCompareValue day'";
                else $queryWhereTmp .= " ".$crit['sql']['operator']." $fieldName $operatorCompare INTERVAL $filterCompareValue DAY";
              } else if (substr($crit['sql']['attribute'], -4) === "Cost" || substr($crit['sql']['attribute'], -7) === "revenue" || substr($crit['sql']['attribute'], -6) === "Amount" || substr($crit['sql']['attribute'], -4) === "Work") {
                $queryWhereTmp .= " ".$crit['sql']['operator']." $table.$fieldName $operatorCompare $filterCompareValue";
              }else{
                $queryWhereTmp .= " ".$crit['sql']['operator']." $table.$fieldName $operatorCompare $filterCompareValue";
              }
          }else {
            $queryWhereTmp.=$crit['sql']['operator'].' '.$critSqlValue;
          }
          if (pq_strlen($crit['sql']['attribute'])>=9 and pq_substr($crit['sql']['attribute'], 0, 2)=='id' and (pq_substr($crit['sql']['attribute'], -7)=='Version' and SqlElement::is_a(pq_substr($crit['sql']['attribute'], 2), 'Version')) and $crit['sql']['operator']=='IN') {
            $scope=pq_substr($crit['sql']['attribute'], 2);
            $vers=new OtherVersion();
            $queryWhereTmp.=" or exists (select 'x' from ".$vers->getDatabaseTableName()." VERS "." where VERS.refType=".Sql::str($objectClass)." and VERS.refId=".$table.".id and scope=".Sql::str($scope)." and VERS.idVersion IN ".$critSqlValue.")";
          } else if ($crit['sql']['attribute']=='idClient' and $crit['sql']['operator']=='IN' and property_exists($objectClass, 'idClient') and property_exists($objectClass, '_OtherClient')) {
            $otherclient=new OtherClient();
            $queryWhereTmp.=" or exists (select 'x' from ".$otherclient->getDatabaseTableName()." other "." where other.refType=".Sql::str($objectClass)." and other.refId=".$table.".id and other.idClient IN ".$critSqlValue.")";
          }
          if ($crit['sql']['operator']=='NOT IN' or $crit['sql']['operator']=='NOT LIKE') {
            $queryWhereTmp.=" or ".$table.".".$crit['sql']['attribute']." IS NULL ";
          }
          if ($crit['sql']['operator']=='=' and ($critSqlValue=="'0'" or $critSqlValue=='0')) {
            $queryWhereTmp.=' or '.$table.".".$crit['sql']['attribute'].' is null ';
          }
          if (pq_trim($crit['sql']['operator'])!='exists' and pq_trim($crit['sql']['operator'])!='not exists') {
            $queryWhereTmp.=")";
          }
        }
      }
      if (isset($crit['orOperator']) and $crit['orOperator']=='1' and $i!=0) {
        $queryWhereTmp.=')';
      }
    }
    $queryWhere.=$queryWhereTmp;
  }
}

function appendLogicalOperator(&$queryWhereTmp, $arrayFilter, $i, $crit) {
  if (isset($crit['orOperator']) && $crit['orOperator'] == "1") {
    $queryWhereTmp .= ' or ';
  } else if (count($arrayFilter) > 1 && $i + 1 < count($arrayFilter)
      && isset($arrayFilter[$i + 1]['orOperator']) && $arrayFilter[$i + 1]['orOperator'] == '1') {
        $queryWhereTmp .= ' and ';
        for ($j = $i + 1; $j < count($arrayFilter) && $arrayFilter[$j]['orOperator'] == '1'; $j++) {
          $queryWhereTmp .= '(';
        }
      } else {
        $queryWhereTmp .= ' and ';
      }
}

function jsonDumpObj($obj, $included=false, $parentObj=null, $selectedFields=null) {
  $res="";
  if (method_exists($obj, 'setAttributes') and $selectedFields==null) {
    $obj->setAttributes();
  }
  $selectedFieldsTemp=($selectedFields)?array_flip($selectedFields):array();
  foreach ($obj as $fld=>$val) {
    if (is_object($val)) {
      $res.=jsonDumpObj($val, true, $obj,$selectedFields);
    } else if (pq_substr($fld, 0, 1)=='_' or (! $obj->isAttributeSetToField($fld, 'forceExport') and $obj->isAttributeSetToField($fld, 'hidden')) or $obj->isAttributeSetToField($fld, 'noExport') or $fld=='apiKey' or $fld=='password' or $included and ($fld=='id' or $fld=='refType' or $fld=='refId' or $fld=='refName' or $fld=='handled' or $fld=='done' or $fld=='idle' or $fld=='cancelled')) {
      // Nothing
    } else if ($included and $parentObj and property_exists($parentObj, $fld)) {
      // Nothing - filed already exists on parent object, so avoid dupplicate
    } else {
      if ($fld=='name' and property_exists($obj, '_isNameTranslatable') and $obj->_isNameTranslatable) {
        $val=i18n($val);
      }
      $isFk=isForeignKey($fld,get_class($obj));
      $fkwa=foreignKeyWithoutAlias($fld);
      $fkoa=foreignKeyOnlyAlias($fld);
      $fkoaEncode=htmlEncode($fkoa);
      if ($selectedFields==null or (is_array($selectedFields) and in_array($fkoaEncode,$selectedFields))) {
        if ($res!="" or $included) {
          $res.=", ";
        }
        $res.='"'.$fkoaEncode.'":"'.htmlEncodeJson($val).'"';
        if ($selectedFields) {
          unset($selectedFieldsTemp[$fld]);
          if (count($selectedFieldsTemp)==0) break;
        }
      }
      //if (pq_substr($fld, 0, 2)=='id' and pq_strlen($fld)>2) {
      if ($isFk) {
        $fld__=$fkwa;
        $idclass=pq_substr($fld__, 2);
        $classMapping = [
          'SynchronizationItem' => 'SynchronizedItems',
        ];
        if (isset($classMapping[$idclass])) {
          $idclass = $classMapping[$idclass];
        }
        if (pq_strtoupper(pq_substr($idclass, 0, 1))==pq_substr($idclass, 0, 1) and property_exists($idclass, 'name')) {
          if (pq_substr($fkoa,0,2)=='id') {
            $nameFld='name'.pq_substr($fkoa, 2);
          } else {
            $nameFld=$fkoa.'Name';
          }
          if ($selectedFields==null or (is_array($selectedFields) and in_array($nameFld,$selectedFields))) {
            $val2=SqlList::getNameFromId($idclass, $val);
            if ($res!="" or $included) {
              $res.=", ";
            }
            $res.='"'.$nameFld.'":"'.htmlEncodeJson($val2).'"';
            if ($selectedFields) {
              unset($selectedFieldsTemp[$nameFld]);
              if (count($selectedFieldsTemp)==0) break;
            }
          }
        }
      }
    }
  }
  if (property_exists($obj, 'refId') and property_exists($obj, 'refType') and !property_exists($obj, 'refName') and $obj->refId!="" and $obj->refType!="" and !$included) {
    $idclass=$obj->refType;
    if (pq_strtoupper(pq_substr($idclass, 0, 1))==pq_substr($idclass, 0, 1) and property_exists($idclass, 'name')) {
      $res.=", ";
      $res.='"refName":"'.htmlEncodeJson(SqlList::getNameFromId($idclass, $obj->refId)).'"';
    }
  }
  return $res;
}
