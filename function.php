<?php


/*ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);*/

$obj = new functions;
if ($_REQUEST['action'] == 'upload') {
    $obj->upload();
} else if ($_REQUEST['action'] == 'download') {
    $obj->download_file();
} else if ($_REQUEST['action'] == 'check_file') {
    $obj->check_file();
}

class functions {
    public function upload() {
        $data = $_POST['data'];
        $decoded_data = $this->base_decode($data);
        $this->put_data($decoded_data);
        if ($_REQUEST['file_type'] == 'xref1') {
            $file = 'upload_file/xml_xref2.xml';
            if (file_exists($file)) {
                echo 'Both files uploaded successfully you can download now';
            } else {
                echo 'First file uploaded successfully.Please upload second file';
            }
        } else if ($_REQUEST['file_type'] == 'xref2') {
            $file = 'upload_file/xml_xref1.xml';
            if(!empty($_REQUEST['input_file_name'])){
                session_start();
                $_SESSION['input_file_name']=$_REQUEST['input_file_name'];
            }
            if (file_exists($file)) {
                echo 'Both files uploaded successfully you can download now';
            } else {
                echo 'Second file uploaded successfully.Please upload first file';
            }
        }
    }

    public function base_decode($data) {
        $decode = '';
        if (!empty($data)) {
            $string = explode(',', $data);
            if (!empty($string[1])) {
                $decode = base64_decode($string[1]);
            }
        }
        return $decode;
    }

    public function put_data($content) {
        $path = "upload_file";
        if (!is_dir($path)) {
            mkdir($path, 0777, TRUE);
        }
        /*
          check file type
         */
        if ($_REQUEST['file_type'] == 'xref1') {
            $file_name = "xml_xref1.xml";
        } else {
            $file_name = "xml_xref2.xml";
        }
        $file_path = $path . '/' . $file_name;
        /*
          put content in file
         */
        file_put_contents($file_path, $content);
    }

    public function replace_data() {
        $file1 = 'upload_file/xml_xref1.xml';
        $file2 = 'upload_file/xml_xref2.xml';
        $file1_data = file_get_contents($file1);

        $start_tag = strpos($file1_data, '<ref-list>');
        $end_tag   = strpos($file1_data, '</ref-list>');
        if ($start_tag === false) {
            $file1_data = '<ref-list>' . $file1_data;
        }
        if ($end_tag === false) {
            $file1_data = $file1_data . '</ref-list>';
        }

        $p = xml_parser_create();
        xml_parse_into_struct($p, $file1_data, $vals, $index);

        $count       = -1;
        $xref1_value = array();

        foreach ($vals as $key => $xml_tag) {

            if ($xml_tag['tag'] == 'REF' && isset($xml_tag['attributes']['ID'])) {
                $count++;
                $xref1_value[$count]['id'] = $xml_tag['attributes']['ID'];

            } else if ($xml_tag['tag'] == 'SURNAME') {
                /*
                 * FIX 1: Some <surname> tags contain initials packed together
                 * with the family name, e.g. <surname>Zhang Yh</surname> or
                 * <surname>Bligh EG</surname>.  The body text only uses the
                 * bare family name ("Zhang", "Bligh"), so split on the first
                 * space and keep only the family-name portion.
                 */
                $raw   = trim($xml_tag['value']);
                $parts = explode(' ', $raw);
                $xref1_value[$count]['surname'][] = $parts[0];

            } else if ($xml_tag['tag'] == 'COLLAB') {
                /*
                 * FIX 2: Some references use <collab> instead of <surname>
                 * (e.g. MOCEE, APHA, Rand MC et al.).  Treat the first word
                 * of the collab value as a surname so citations like
                 * "(MOCEE 2025)" are matched and wrapped with <xref> tags.
                 */
                if (isset($xml_tag['value'])) {
                    $raw   = trim($xml_tag['value']);
                    $parts = explode(' ', $raw);
                    $xref1_value[$count]['surname'][] = $parts[0];
                }

            } else if ($xml_tag['tag'] == 'YEAR') {
                $xref1_value[$count]['year'] = trim($xml_tag['value']);
            }
        }

        $file1_arr = $xref1_value;

        $file2_data = file_get_contents($file2);

        foreach ($xref1_value as $key1 => $value) {
            $search  = '';
            $replace = '';

            if (!empty($value['surname']) && !empty($value['year'])) {

                preg_match_all('/\([^)]+\)/', $value['surname'][0], $braces_cap);
                if (count($braces_cap[0]) > 0) {
                    $phrase              = $braces_cap[0][0];
                    $start               = array("(", ")");
                    $end                 = array("", "");
                    $name_no_braces      = str_replace($start, $end, $phrase);
                    $value['surname'][0] = $name_no_braces;
                }

                $posibilites = array(
                    0 => $value['surname'][0],
                );

                if (count($value['surname']) > 1) {
                    $posibilites[1] = $value['surname'][0] . ' and ' . $value['surname'][1];
                    $posibilites[2] = $value['surname'][0] . ' et al.';
                }

                foreach ($posibilites as $pos_key => $posi) {

                    // pattern: "Author Year"  e.g. Zhang 2023
                    if (strpos($file2_data, $posi . ' ' . $value['year']) !== false) {
                        unset($file1_arr[$key1]);
                        $search     = $posi . ' ' . $value['year'];
                        $replace    = '<xref ref-type="bibr" rid="' . $value['id'] . '">' . $posi . ' ' . $value['year'] . '</xref>';
                        $file2_data = str_replace($search, $replace, $file2_data);
                    }

                    // pattern: "Author, Year"  e.g. Zhang, 2023
                    if (strpos($file2_data, $posi . ', ' . $value['year']) !== false) {
                        unset($file1_arr[$key1]);
                        $search     = $posi . ', ' . $value['year'];
                        $replace    = '<xref ref-type="bibr" rid="' . $value['id'] . '">' . $posi . ', ' . $value['year'] . '</xref>';
                        $file2_data = str_replace($search, $replace, $file2_data);
                    }

                    // pattern: "Author,Year"  e.g. Zhang,2023
                    if (strpos($file2_data, $posi . ',' . $value['year']) !== false) {
                        unset($file1_arr[$key1]);
                        $search     = $posi . ',' . $value['year'];
                        $replace    = '<xref ref-type="bibr" rid="' . $value['id'] . '">' . $posi . ',' . $value['year'] . '</xref>';
                        $file2_data = str_replace($search, $replace, $file2_data);
                    }

                    // pattern: "Author (Year)"  e.g. Zhang (2023) — only year gets wrapped
                    if (strpos($file2_data, $posi . ' (' . $value['year'] . ')') !== false) {
                        unset($file1_arr[$key1]);
                        $search     = $posi . ' (' . $value['year'] . ')';
                        $replace    = $posi . ' (<xref ref-type="bibr" rid="' . $value['id'] . '">' . $value['year'] . '</xref>)';
                        $file2_data = str_replace($search, $replace, $file2_data);
                    }

                    // pattern: "Author(Year)"  e.g. Zhang(2023)
                    if (strpos($file2_data, $posi . '(' . $value['year'] . ')') !== false) {
                        unset($file1_arr[$key1]);
                        $search     = $posi . '(' . $value['year'] . ')';
                        $replace    = $posi . '(<xref ref-type="bibr" rid="' . $value['id'] . '">' . $value['year'] . '</xref>)';
                        $file2_data = str_replace($search, $replace, $file2_data);
                    }
                }
            }
        }

        return $file2_data;
    }

    public function download_file() {
        session_start();
        if (!empty($_REQUEST['file_name'])) {
            $file_name = $_REQUEST['file_name'] . '.xml';
        } else if (!empty($_SESSION['input_file_name'])) {
            $file_name = $_SESSION['input_file_name'] . '.xml';
        } else {
            $file_name = 'output.xml';
        }

        $file1 = 'upload_file/xml_xref1.xml';
        $file2 = 'upload_file/xml_xref2.xml';
        if (file_exists($file1) && file_exists($file2)) {
            $data = $this->replace_data();
            header('Content-type: text/xml');
            header('Content-Disposition: attachment; filename="' . $file_name . '"');
            echo $data;
            unlink($file1);
            unlink($file2);
            session_destroy();
        }
    }

    public function check_file() {
        $file1 = 'upload_file/xml_xref1.xml';
        $file2 = 'upload_file/xml_xref2.xml';
        if (file_exists($file1) && file_exists($file2)) {
            echo 'sucess';
        } else if (!file_exists($file1) && !file_exists($file2)) {
            echo 'Please upload both files';
        } else if (!file_exists($file1)) {
            echo 'Please upload first files';
        } else if (!file_exists($file2)) {
            echo 'Please upload second files';
        }
    }
}

?>