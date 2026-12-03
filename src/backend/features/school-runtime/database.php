<?php
declare(strict_types=1);
require_once __DIR__.'/scope.php';

/** Complete canonical table allowlist. A school never maps to the UB table names. */
const FLOW_SCHOOL_TABLES = [
 'advising_messages','advising_message_versions','advising_message_requests',
 'courses','messages','password_reset_otps','students','student_career_tags',
 'student_course_favorites','student_interests','student_notes','student_programs','users',
 'degree_programs','degree_program_courses','appointments','advisor_schedules','advisor_availability',
 'appointment_requests','interest_groups','interest_group_memberships','interest_group_posts',
 'interest_group_meetup_slots','interest_group_meetup_availability','interest_group_meetups',
 'interest_group_meetup_announcements','interest_group_meetup_rsvps',
 'student_degree_plan','interest_group_post_comments','interest_group_post_likes',
 'interest_group_membership_requests','approved_advisors','advisor_profiles','advisor_registration_otps',
 'student_course_schedule','degree_program_course_layout','meeting_private_notes','meeting_summaries',
 'degree_program_builder','degree_program_requirement_slots','student_flowsheet_preferences',
 'student_flowsheet_snapshots','student_requirement_choices','student_requirement_plan_sources','degree_program_admission_versions',
 'student_profile_extensions','notifications','student_flowsheet_snapshot_courses',
 'student_flowsheet_snapshot_requirements','student_flowsheet_snapshot_options',
 'interest_group_comment_likes','todos','student_advisor_requests','student_advisor_relationships',
 'advisor_final_grades','interest_group_post_attachments','interest_group_attachment_cleanup',
 'interest_group_attachment_contents',
 'course_requisite_rules','school_account_links','school_runtime_settings','school_curriculum_sources',
];

/** Rewrite only known SQL identifiers, never values such as a title or message body. */
function schoolRuntimeSql(string $sql,string $school): string
{
    $prefix=schoolRuntimeTablePrefix($school);
    $tables=array_fill_keys(FLOW_SCHOOL_TABLES,true);
    $metadata=(bool)preg_match('/\b(?:SHOW\s+TABLES|PRAGMA\s+table_info|sqlite_master|information_schema)\b/i',$sql);
    $out='';$n=strlen($sql);$tokens=[];
    for($i=0;$i<$n;){
        $c=$sql[$i];
        if(($c==='-'&&substr($sql,$i,2)==='--')||$c==='#'){
            $end=strpos($sql,"\n",$i);$end=$end===false?$n:$end+1;$out.=substr($sql,$i,$end-$i);$i=$end;continue;
        }
        if(substr($sql,$i,2)==='/*'){
            $end=strpos($sql,'*/',$i+2);$end=$end===false?$n:$end+2;$out.=substr($sql,$i,$end-$i);$i=$end;continue;
        }
        if($c==="'"||$c==='"'||$c==='`'){
            $quote=$c;$start=$i++;$value='';
            while($i<$n){
                if($sql[$i]==='\\'&&$i+1<$n){$value.=substr($sql,$i,2);$i+=2;continue;}
                if($sql[$i]===$quote){if($i+1<$n&&$sql[$i+1]===$quote){$value.=$quote.$quote;$i+=2;continue;}$i++;break;}
                $value.=$sql[$i++];
            }
            if(($quote==='`'||$metadata)&&isset($tables[strtolower($value)]))$out.=$quote.$prefix.strtolower($value).$quote;
            else $out.=substr($sql,$start,$i-$start);
            if($quote==='`')$tokens[]=isset($tables[strtolower($value)])?$prefix.strtolower($value):strtolower($value);
            continue;
        }
        if(ctype_alpha($c)||$c==='_'){
            $start=$i++;while($i<$n&&(ctype_alnum($sql[$i])||$sql[$i]==='_'))$i++;
            $word=substr($sql,$start,$i-$start);$mapped=isset($tables[strtolower($word)])&&($start===0||!in_array($sql[$start-1],[':', '@'],true))?$prefix.strtolower($word):$word;$out.=$mapped;$tokens[]=strtolower($mapped);continue;
        }
        if(in_array($c,['(',')','.', ';'],true))$tokens[]=$c;
        $out.=$c;$i++;
    }
    // Refuse unknown/external tables instead of falling back to the shared UB data.
    foreach($tokens as $i=>$token){
        $target=in_array($token,['from','join','into','references','table'],true)||($token==='update'&&($i===0||$tokens[$i-1]===';'));
        if(!$target)continue;
        $j=$i+1;while(isset($tokens[$j])&&in_array($tokens[$j],['if','not','exists'],true))$j++;
        $name=$tokens[$j]??null;if($name===null||$name==='(')continue;
        if($name==='information_schema'&&in_array($tokens[$j+2]??'',['columns','tables'],true))continue;
        if($name==='sqlite_master')continue;
        if(!str_starts_with($name,$prefix)||!preg_match('/\A[a-z0-9_]+\z/D',$name))throw new DomainException('Unscoped table access is not allowed.');
    }
    if(preg_match('/\ASHOW\s+TABLES\b/i',trim($out))&&!preg_match('/\bLIKE\s+\x27'.preg_quote($prefix,'/').'/i',$out))throw new DomainException('Unscoped table discovery is not allowed.');
    // Discovery is restricted to this namespace; it must not enumerate other schools/UB.
    if(stripos($out,'information_schema')!==false){
        $count=0;$out=preg_replace('/TABLE_SCHEMA\s*=\s*DATABASE\(\)/i',"$0 AND LEFT(TABLE_NAME,".strlen($prefix).")='$prefix'",$out,1,$count);
        if($count!==1)throw new DomainException('Unsupported unscoped metadata query.');
    }
    if(stripos($out,'sqlite_master')!==false){
        $count=0;$out=preg_replace("/type\\s*=\\s*'table'/i","$0 AND substr(name,1,".strlen($prefix).")='$prefix'",$out,1,$count);
        if($count!==1)throw new DomainException('Unsupported unscoped metadata query.');
    }
    return $out;
}

class SchoolRuntimeStatement extends PDOStatement
{
    protected function __construct(private string $school) {}
    private function scopedValue(mixed $value): mixed
    {
        if(is_string($value)&&in_array(strtolower($value),FLOW_SCHOOL_TABLES,true)&&preg_match('/information_schema|sqlite_master|SHOW\s+TABLES|PRAGMA\s+table_info/i',$this->queryString))return schoolRuntimeTablePrefix($this->school).strtolower($value);
        return $value;
    }
    public function execute(?array $params=null): bool
    {
        if($params!==null)$params=array_map(fn($v)=>$this->scopedValue($v),$params);
        return parent::execute($params);
    }
    public function bindValue(string|int $param,mixed $value,int $type=PDO::PARAM_STR): bool
    {return parent::bindValue($param,$this->scopedValue($value),$type);}
}

/** Same database connection; canonical feature SQL is confined to a school's table group. */
class SchoolScopedPDO extends PDO
{
    private string $school;
    public function __construct(string $dsn,?string $username=null,?string $password=null,?array $options=null,?string $school=null)
    {
        $this->school=$school??(defined('FLOW_RUNTIME_SCHOOL')?FLOW_RUNTIME_SCHOOL:'');
        $prefix=schoolRuntimeTablePrefix($this->school);
        parent::__construct($dsn,$username,$password,$options??[]);
        // Use the unmodified parent here: this small central registry is deliberately shared.
        $active=PHP_SAPI==='cli'?'IN (1,2)':'=1';
        $q=parent::prepare('SELECT table_prefix FROM flow_partner_schools WHERE school_key=? AND active '.$active);
        $q->execute([$this->school]);
        if($q->fetchColumn()!==$prefix)throw new RuntimeException('This school workspace is not initialized.');
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS,[SchoolRuntimeStatement::class,[$this->school]]);
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {return parent::prepare(schoolRuntimeSql($query,$this->school),$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false
    {
        $query=schoolRuntimeSql($query,$this->school);
        return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);
    }
    public function exec(string $statement): int|false
    {return parent::exec(schoolRuntimeSql($statement,$this->school));}
}
