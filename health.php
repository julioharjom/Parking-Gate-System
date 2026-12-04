<?php
/** Health check untuk Railway — selalu 200 selama server PHP hidup. */
header('Content-Type: text/plain; charset=utf-8');
echo 'OK';
