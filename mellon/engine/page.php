<?php

class Page {

    public $page;
    public $include;

    public function __construct() {
        $this->page = $this->getPageURI();
    }

    public function getURI($index = null) {
        $uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
        $path = trim(parse_url($uri, PHP_URL_PATH), '/');
        $page = $path === '' ? [] : explode('/', $path);
        if ($index === null) {
            return $page;
        } else {
            return isset($page[$index]) ? $page[$index] : "";
        }
    }
    
    public function baseURI($index = null) {
        return '';
    }

    public function getFullURI() {
        return isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
    }

    public function getPageURI() {
        if ($this->getURI(0) != "") {
            return $this->getURI(0);
        } else {
            return 'home';
        }
    }
}
