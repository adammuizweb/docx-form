<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/validation.php';
require dirname(__DIR__) . '/includes/descriptor.php';
require dirname(__DIR__) . '/includes/docx.php';
$failures=0;$check=static function(bool $ok,string $message)use(&$failures):void{echo($ok?'ok':'not ok').' - '.$message.PHP_EOL;if(!$ok)$failures++;};$throws=static function(callable $fn):bool{try{$fn();return false;}catch(DomainException|RuntimeException){return true;}};
$directory=sys_get_temp_dir().'/dxf-test-'.bin2hex(random_bytes(6));mkdir($directory,0700,true);
$make=static function(string $path,string $document,array $extra=[]):void{$zip=new ZipArchive();if($zip->open($path,ZipArchive::CREATE|ZipArchive::EXCL)!==true)throw new RuntimeException('fixture');$zip->addFromString('[Content_Types].xml','<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');$zip->addFromString('_rels/.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="r1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');$zip->addFromString('word/document.xml',$document);foreach($extra as $name=>$value)$zip->addFromString($name,$value);$zip->close();};
$word='<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>{{person.</w:t></w:r><w:r><w:t>full_name}}</w:t></w:r></w:p></w:body></w:document>';
$source=$directory.'/source.docx';$make($source,$word);$descriptor=dxf_descriptor_validate(['schema'=>'docx-form/v1','document_filename'=>'result.docx','fields'=>[['key'=>'person.full_name','label'=>'Full name','type'=>'text','required'=>true,'max_length'=>160,'token'=>'{{person.full_name}}']], 'print'=>[]]);
$metadata=dxf_validate_docx($source,$descriptor);$check($metadata['entries']===3,'valid minimal DOCX and split placeholder pass');
$output=$directory.'/output.docx';dxf_generate_docx($source,$descriptor,['person.full_name'=>'A < B & "quoted"'],$output);$zip=new ZipArchive();$zip->open($output);$xml=(string)$zip->getFromName('word/document.xml');$zip->close();$dom=dxf_xml_document($xml,'word/document.xml');$check(str_contains($dom->textContent,'A < B & "quoted"')&&!str_contains($xml,'< B'),'user values are serialized as XML text, not markup');
$traversal=$directory.'/traversal.docx';$make($traversal,$word,['../escape.xml'=>'<x/>']);$check($throws(static fn()=>dxf_validate_docx($traversal,$descriptor)),'ZIP traversal is rejected');
$dateDescriptor = dxf_descriptor_validate(['schema'=>'docx-form/v1','document_filename'=>'dated.docx','fields'=>[
    ['key'=>'signed_on','label'=>'Date','type'=>'date','required'=>true],
    ['key'=>'optional_date','label'=>'Optional date','type'=>'date'],
    ['key'=>'reference','label'=>'Reference','type'=>'text'],
]]);
$dateSource = $directory . '/dated-source.docx';
$make($dateSource, str_replace('{{person.</w:t></w:r><w:r><w:t>full_name}}', '{{signed_</w:t></w:r><w:r><w:t>on}} {{optional_date}} {{reference}}', $word));
foreach (['2026-01-31'=>'31-01-2026', '2024-02-29'=>'29-02-2024'] as $iso => $display) {
    $values = dxf_validate_values($dateDescriptor, ['signed_on'=>$iso,'optional_date'=>'','reference'=>$iso], 'self_declared')['values'];
    $before = dxf_values_json($dateDescriptor, $values);
    $dateOutput = $directory . '/date-' . $iso . '.docx';
    dxf_generate_docx($dateSource, $dateDescriptor, $values, $dateOutput);
    $zip = new ZipArchive(); $zip->open($dateOutput);
    $dateXml = (string)$zip->getFromName('word/document.xml'); $zip->close();
    $check(dxf_xml_document($dateXml, 'word/document.xml')->textContent === $display . '  ' . $iso, 'DOCX formats only date fields, preserves empty dates and date-like text: ' . $iso);
    $check(dxf_values_json($dateDescriptor, $values) === $before && $values['signed_on'] === $iso, 'generation preserves canonical input and integrity hash: ' . $iso);
}
$check($throws(static fn()=>dxf_display_field_value(['type'=>'date'], '2026-02-29')), 'invalid calendar date is not silently rolled forward');
$collision=$directory.'/collision.docx';$make($collision,$word,['WORD/document.xml'=>$word]);$check($throws(static fn()=>dxf_validate_docx($collision,$descriptor)),'case-colliding ZIP entries are rejected');
$external=$directory.'/external.docx';$make($external,$word,['word/_rels/document.xml.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="x" TargetMode="External" Target="https://example.test/x"/></Relationships>']);$check($throws(static fn()=>dxf_validate_docx($external,$descriptor)),'external relationships are rejected');
$attachedRelationship=$directory.'/attached-relationship.docx';$make($attachedRelationship,$word,['word/_rels/settings.xml.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="x" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/attachedTemplate" Target="template.dotx"/></Relationships>']);$check($throws(static fn()=>dxf_validate_docx($attachedRelationship,$descriptor)),'attached-template relationship types are rejected');
$macro=$directory.'/macro.docx';$make($macro,$word,['word/vbaProject.bin'=>'binary']);$check($throws(static fn()=>dxf_validate_docx($macro,$descriptor)),'macro payloads are rejected');
$encrypted=$directory.'/encrypted.docx';$make($encrypted,$word);$encryptedZip=new ZipArchive();$encryptedZip->open($encrypted);$encryptedZip->setPassword('fixture-password');$encryptedSet=$encryptedZip->setEncryptionName('word/document.xml',ZipArchive::EM_AES_256,'fixture-password');$encryptedZip->close();$check($encryptedSet&&$throws(static fn()=>dxf_validate_docx($encrypted,$descriptor)),'encrypted entries are rejected');
$bomb=$directory.'/ratio.docx';$make($bomb,$word,['word/media/blob.bin'=>str_repeat("\0",1048576)]);$check($throws(static fn()=>dxf_validate_docx($bomb,$descriptor)),'unsafe compression ratios are rejected');
$malformed=$directory.'/malformed.docx';$make($malformed,'<w:document>');$check($throws(static fn()=>dxf_validate_docx($malformed,$descriptor)),'malformed XML is rejected');
$doctype=$directory.'/doctype.docx';$make($doctype,'<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e "x">]><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>&e;{{person.full_name}}</w:t></w:r></w:p></w:body></w:document>');$check($throws(static fn()=>dxf_validate_docx($doctype,$descriptor)),'DOCTYPE and entity declarations are rejected');
$utf16=$directory.'/utf16.docx';$make($utf16,"\xFF\xFE".mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"/>','UTF-16LE','UTF-8'));$check($throws(static fn()=>dxf_validate_docx($utf16,$descriptor)),'non-UTF-8 XML is rejected');
$active=['fldSimple'=>'<w:fldSimple w:instr="INCLUDETEXT https://example.test/x"/>','fldChar'=>'<w:fldChar w:fldCharType="begin"/>','instrText'=>'<w:instrText>DDEAUTO calc</w:instrText>','dataBinding'=>'<w:dataBinding w:xpath="/x"/>','attachedTemplate'=>'<w:attachedTemplate/>','customXml'=>'<w:customXml><w:r><w:t>x</w:t></w:r></w:customXml>'];
foreach($active as $name=>$markup){$path=$directory.'/active-'.$name.'.docx';$make($path,'<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$markup.'<w:p><w:r><w:t>{{person.full_name}}</w:t></w:r></w:p></w:body></w:document>');$check($throws(static fn()=>dxf_validate_docx($path,$descriptor)),'Word '.$name.' constructs are rejected');}
foreach(scandir($directory)?:[] as $entry)if($entry!=='.'&&$entry!=='..')unlink($directory.'/'.$entry);rmdir($directory);exit($failures===0?0:1);
