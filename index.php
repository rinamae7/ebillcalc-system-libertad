<?php
header('Location: login.php?portal=' . (($_GET['portal'] ?? '') === 'user' ? 'user' : 'admin'));
exit();
