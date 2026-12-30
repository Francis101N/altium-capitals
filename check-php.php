<?php
echo 'PHP Version: ' . PHP_VERSION . '<br>';
echo 'Fileinfo loaded: ' .
    (extension_loaded('fileinfo') ? 'YES' : 'NO') . '<br>';
echo 'finfo class exists: ' .
    (class_exists('finfo') ? 'YES' : 'NO') . '<br>';