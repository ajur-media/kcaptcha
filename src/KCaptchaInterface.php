<?php

namespace AJUR\Template;

interface KCaptchaInterface
{
    public function __construct(array $config = []);

    public function display($type = null, $file = null):void;

    public function getKeyString():string;

    public function &getImageResource();

}