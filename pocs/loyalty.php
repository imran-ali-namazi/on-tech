<div class="container my-4">
<form action="./" verb="GET">
<input name="deepuid" placeholder="User Unique ID" />
<input type="submit" value="Check Balance" />
</form>
<?php
$id = getQueryParameter('deepuid');
if (!$id) {
	echo 'Enter a User Id';
} else {
	echo '<b>user</b>: ' . $id . BRNL;
	$tsv = ($fwe = NODEPATH . '/data/' . $id) . '.tsv';
	if (!disk_file_exists($tsv)) {
		echo 'Invalid User Id / User Not Setup';
	} else {
		$sheet = getSheet($tsv, false);
		foreach ($sheet->rows as $item)
			echo '<hr />' . '<b>' . $sheet->getValue($item, 'field') . '</b>: ' . $sheet->getValue($item, 'value') . NEWLINE;
		echo '<hr />';
		if (!disk_file_exists($txt = $fwe . '.txt')) {
			echo 'Balance Invalid, see if something went wrong in user setup';
		} else {
			echo '<b>balance</b>: ' . disk_file_get_contents($txt) . ' points';
		}
		echo '<hr />'; 
		if (!disk_file_exists($log = $fwe . '.log')) {
			echo 'No Transactions Yet';
		} else {
			echo '<b>history</b>: <textarea class="w-100 vh-25">' . disk_file_get_contents($log) . '</textarea>';
		}
	}
}

?>
</div>
