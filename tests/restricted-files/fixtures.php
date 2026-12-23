<?php

// Throwaway test system ONLY. Builds one fonds holding a description, with a master,
// reference and thumbnail file plus extracted text, for every way a record can be closed.
// Run as root: php fixtures.php --i-am-a-throwaway-system <atom root> <database> <sample.jpg>
// Writes fixtures.json (root only: it holds no credentials) next to this script's cwd.

if (($argv[1] ?? '') !== '--i-am-a-throwaway-system' || 5 !== $argc) {
    fwrite(STDERR, "Refusing: this writes records straight into the database.\n");
    exit(2);
}
[, , $root, $database, $sample] = $argv;
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(null, 'root', '', $database, null, '/var/run/mysqld/mysqld.sock');
$db->set_charset('utf8mb4');
if ($db->query("select 1 from slug where slug='rfx-fonds'")->num_rows) {
    exit("fixtures already exist\n");
}
$now = date('Y-m-d H:i:s');
$past = date('Y-m-d', strtotime('-5 days'));
$soon = date('Y-m-d', strtotime('+5 days'));
$long = date('Y-m-d', strtotime('-60 days'));
$ins = function (string $sql) use ($db): int {
    $db->query($sql);

    return (int) $db->insert_id;
};
$obj = fn (string $class): int => $ins("insert into object (class_name,created_at,updated_at,serial_number) values ('{$class}','{$now}','{$now}',0)");
$has = fn (string $t): bool => $db->query("show tables like '{$t}'")->num_rows > 0;

// Which usages (140 master, 141 reference, 142 thumbnail) must be closed to the public.
// "observe": no rule is written down, so the result is recorded and not failed.
$all = [140, 141, 142];
$cases = [
    'control' => ['closed' => [140]],
    'draft' => ['closed' => $all, 'draft' => true],
    'emb-full' => ['closed' => $all, 'embargo' => ['full', $past, null]],
    'emb-metadata' => ['closed' => $all, 'embargo' => ['metadata_only', $past, null]],
    'emb-digital' => ['closed' => [140, 141], 'embargo' => ['digital_only', $past, null]],
    'emb-partial' => ['closed' => [140], 'embargo' => ['partial', $past, null]],
    'emb-expired' => ['closed' => [140], 'embargo' => ['full', $long, $past]],
    'emb-future' => ['closed' => [140], 'embargo' => ['full', $soon, null]],
    'class' => ['closed' => $all, 'class' => true],
    'donor' => ['closed' => $all, 'donor' => true],
    'icip' => ['closed' => $all, 'icip' => true],
    'odrl' => ['closed' => $all, 'odrl' => true],
];
foreach (['emb-full', 'class', 'donor', 'icip'] as $parent) {
    $cases[$parent]['child'] = ['closed' => $all];
}
$cases['emb-digital']['child'] = ['closed' => [140, 141], 'observe' => true];
$cases['emb-metadata']['child'] = ['closed' => $all, 'observe' => true];

$secret = $db->query('select id from security_classification where level>=3 order by level limit 1')->fetch_row()[0] ?? null;
$out = [];
$skipped = [];
$right = (int) $db->query('select rgt from information_object where id=1')->fetch_row()[0];
$pos = $right;
$make = function (string $name, array $case, int $parent) use (&$make, &$pos, &$out, &$skipped, $db, $ins, $obj, $has, $root, $sample, $now, $past, $secret): void {
    $id = $obj('QubitInformationObject');
    $lft = $pos++;
    $slug = "rfx-{$name}";
    $token = 'k'.substr(md5($slug.microtime()), 0, 12);
    $ins("insert into information_object (id,identifier,level_of_description_id,parent_id,display_standard_id,lft,rgt,source_culture) values ({$id},'RFX{$id}',(select level_of_description_id from (select level_of_description_id from information_object where level_of_description_id is not null limit 1) x),{$parent},1154,{$lft},0,'en')");
    $ins("insert into information_object_i18n (id,culture,title,scope_and_content) values ({$id},'en','Restricted fixture {$name} t{$token}','Scope of {$name}')");
    $ins("insert into slug (object_id,slug) values ({$id},'{$slug}')");
    $ins("insert into status (object_id,type_id,status_id,serial_number) values ({$id},158,".(empty($case['draft']) ? 160 : 159).',0)');
    $dos = [];
    if ('fonds' !== $name) {
        $dir = "/uploads/r/rfx/{$slug}/";
        @mkdir($root.$dir, 0775, true);
        $master = 0;
        foreach ([140 => '', 141 => '_141', 142 => '_142'] as $usage => $suffix) {
            $file = "{$token}{$suffix}.jpg";
            // A marker after the JPEG end makes every copy's bytes recognisable.
            file_put_contents($root.$dir.$file, file_get_contents($sample)."RFX-{$token}-{$usage}-RFX");
            $do = $obj('QubitDigitalObject');
            $size = filesize($root.$dir.$file);
            $sum = hash_file('sha256', $root.$dir.$file);
            $ins("insert into digital_object (id,object_id,parent_id,usage_id,mime_type,media_type_id,name,path,byte_size,checksum,checksum_type) values ({$do},".(140 === $usage ? $id : 'NULL').','.(140 === $usage ? 'NULL' : $master).",{$usage},'image/jpeg',136,'{$file}','{$dir}',{$size},'{$sum}','sha256')");
            if (140 === $usage) {
                $master = $do;
            }
            $dos[$usage] = ['id' => $do, 'path' => $dir.$file, 'name' => $file];
        }
        $prop = $ins("insert into property (object_id,scope,name,source_culture,serial_number) values ({$master},'Text extracted from source PDF file''s text layer using pdftotext','transcript','en',0)");
        $ins("insert into property_i18n (id,culture,value) values ({$prop},'en','extracted x{$token} text')");
    }
    if (isset($case['embargo'])) {
        [$type, $start, $end] = $case['embargo'];
        $ins("insert into rights_embargo (object_id,embargo_type,reason,start_date,end_date,status) values ({$id},'{$type}','other','{$start}',".($end ? "'{$end}'" : 'NULL').",'active')");
    }
    if (!empty($case['class'])) {
        $secret ? $ins("insert into object_security_classification (object_id,classification_id,assigned_at,active) values ({$id},{$secret},'{$now}',1)") : $skipped[] = $name;
    }
    if (!empty($case['donor'])) {
        if ($has('object_rights_holder') && $has('donor_agreement_restriction')) {
            $donor = $obj('QubitDonor');
            $ins("insert into actor (id,parent_id,source_culture) values ({$donor},3,'en')");
            $ins("insert into actor_i18n (id,culture,authorized_form_of_name) values ({$donor},'en','Fixture donor')");
            $ins("insert into donor (id) values ({$donor})");
            $type = (int) ($db->query('select agreement_type_id from donor_agreement limit 1')->fetch_row()[0] ?? 1);
            $agr = $ins("insert into donor_agreement (agreement_number,donor_id,agreement_type_id,title,status) values ('RFX-{$id}',{$donor},{$type},'Fixture agreement','active')");
            $ins("insert into donor_agreement_restriction (donor_agreement_id,restriction_type,start_date,is_active) values ({$agr},'closure','{$past}',1)");
            $ins("insert into object_rights_holder (object_id,donor_id) values ({$id},{$donor})");
        } else {
            $skipped[] = $name;
        }
    }
    if (!empty($case['icip'])) {
        $has('icip_access_restriction') ? $ins("insert into icip_access_restriction (information_object_id,restriction_type,start_date,applies_to_descendants) values ({$id},'community_permission_required','{$past}',1)") : $skipped[] = $name;
    }
    if (!empty($case['odrl'])) {
        $has('research_rights_policy') ? $ins("insert into research_rights_policy (target_type,target_id,policy_type,action_type) values ('information_object',{$id},'prohibition','use')") : $skipped[] = $name;
    }
    if ('fonds' !== $name) {
        $out[$name] = ['id' => $id, 'slug' => $slug, 'token' => $token, 'do' => $dos, 'closed' => $case['closed'], 'observe' => !empty($case['observe'])];
    }
    if (isset($case['child'])) {
        $make($name.'-child', $case['child'], $id);
    }
    if (isset($case['children'])) {
        foreach ($case['children'] as $n => $c) {
            $make($n, $c, $id);
        }
    }
    $ins("update information_object set rgt={$pos} where id={$id}");
    ++$pos;
};
$db->begin_transaction();
$make('fonds', ['children' => $cases], 1);
$db->query("update information_object set rgt={$pos} where id=1");
$db->commit();
foreach ($skipped as $name) {
    unset($out[$name], $out[$name.'-child']);
}
file_put_contents('fixtures.json', json_encode(['cases' => $out, 'skipped' => $skipped], JSON_PRETTY_PRINT));
echo count($out).' cases; skipped: '.(implode(', ', $skipped) ?: 'none')."\n";
